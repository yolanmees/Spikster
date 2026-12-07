package site

import (
	"crypto/rand"
	"crypto/rsa"
	"crypto/x509"
	"crypto/x509/pkix"
	"encoding/pem"
	"errors"
	"math/big"
	"os"
	"path/filepath"
	"strings"
	"testing"
	"time"
)

func testCertificate(t *testing.T, domain string) (string, string) {
	t.Helper()

	key, err := rsa.GenerateKey(rand.Reader, 2048)
	if err != nil {
		t.Fatalf("generate key: %v", err)
	}
	tmpl := &x509.Certificate{
		SerialNumber: big.NewInt(1),
		Subject:      pkix.Name{CommonName: domain},
		DNSNames:     []string{domain},
		NotBefore:    time.Now().Add(-time.Hour),
		NotAfter:     time.Now().Add(time.Hour),
	}
	der, err := x509.CreateCertificate(rand.Reader, tmpl, tmpl, &key.PublicKey, key)
	if err != nil {
		t.Fatalf("create certificate: %v", err)
	}
	keyDER, err := x509.MarshalPKCS8PrivateKey(key)
	if err != nil {
		t.Fatalf("marshal key: %v", err)
	}

	certPEM := pem.EncodeToMemory(&pem.Block{Type: "CERTIFICATE", Bytes: der})
	keyPEM := pem.EncodeToMemory(&pem.Block{Type: "PRIVATE KEY", Bytes: keyDER})
	return string(certPEM), string(keyPEM)
}

func useCustomCertPaths(t *testing.T) (string, string) {
	t.Helper()

	base := t.TempDir()
	live := filepath.Join(base, "live")
	available := filepath.Join(base, "sites-available")
	for _, dir := range []string{live, available} {
		if err := os.MkdirAll(dir, 0755); err != nil {
			t.Fatalf("make %s: %v", dir, err)
		}
	}

	oldLive, oldAvailable, oldTest, oldReload := customCertLiveDir, customCertAvailableDir, customCertTest, customCertReload
	customCertLiveDir = live
	customCertAvailableDir = available
	customCertTest = func(conf, path string) error { return nil }
	customCertReload = func() error { return nil }
	t.Cleanup(func() {
		customCertLiveDir, customCertAvailableDir, customCertTest, customCertReload = oldLive, oldAvailable, oldTest, oldReload
	})

	return live, filepath.Join(available, "webuser.conf")
}

func TestValidateCertificateChainRejectsMismatchedDomainAndKey(t *testing.T) {
	cert, key := testCertificate(t, "good.example.com")

	if _, _, _, err := validateCertificateChain(cert, cert, key, "other.example.com"); err == nil {
		t.Fatal("want error for domain that the certificate does not cover")
	}
	if _, _, _, err := validateCertificateChain(cert, cert, key, "bad;domain"); err == nil {
		t.Fatal("want error for invalid domain")
	}
	if _, _, _, err := validateCertificateChain(cert+"extra", cert, key, "good.example.com"); err == nil {
		t.Fatal("want error for trailing data in certificate")
	}
	otherKey, _ := testCertificate(t, "good.example.com")
	if _, _, _, err := validateCertificateChain(cert, cert, otherKey, "good.example.com"); err == nil {
		t.Fatal("want error for mismatched key")
	}
}

func TestInstallCustomCertificateWritesValidatedFilesAndVhost(t *testing.T) {
	live, conf := useCustomCertPaths(t)
	cert, key := testCertificate(t, "shop.example.com")
	config := "server {\n    listen 80;\n    server_name shop.example.com;\n}\n"
	if err := os.WriteFile(conf, []byte(config), 0644); err != nil {
		t.Fatalf("write config: %v", err)
	}

	if err := InstallCustomCertificate("webuser", "shop.example.com", cert, cert, key); err != nil {
		t.Fatalf("InstallCustomCertificate: %v", err)
	}

	for _, name := range []string{"cert.pem", "chain.pem", "fullchain.pem", "privkey.pem"} {
		data, err := os.ReadFile(filepath.Join(live, "shop.example.com", name))
		if err != nil || len(data) == 0 {
			t.Errorf("%s missing or empty: %v", name, err)
		}
	}
	info, err := os.Stat(filepath.Join(live, "shop.example.com", "privkey.pem"))
	if err != nil || info.Mode().Perm() != 0600 {
		t.Errorf("private key permissions = %v, %v; want 0600", info, err)
	}

	updated, err := os.ReadFile(conf)
	if err != nil {
		t.Fatalf("read config: %v", err)
	}
	for _, want := range []string{
		"listen 443 ssl;",
		"ssl_certificate " + filepath.Join(live, "shop.example.com") + "/fullchain.pem;",
		"ssl_certificate_key " + filepath.Join(live, "shop.example.com") + "/privkey.pem;",
		customCertStart,
	} {
		if !strings.Contains(string(updated), want) {
			t.Errorf("config missing %q:\n%s", want, updated)
		}
	}
	if !strings.Contains(string(updated), "listen 80;") {
		t.Errorf("plain HTTP block must stay:\n%s", updated)
	}
}

func TestInstallCustomCertificateRollsBackOnFailedTest(t *testing.T) {
	live, conf := useCustomCertPaths(t)
	cert, key := testCertificate(t, "shop.example.com")
	config := "server {\n    listen 80;\n    server_name shop.example.com;\n}\n"
	if err := os.WriteFile(conf, []byte(config), 0644); err != nil {
		t.Fatalf("write config: %v", err)
	}
	if err := os.MkdirAll(filepath.Join(live, "shop.example.com"), 0755); err != nil {
		t.Fatalf("make cert dir: %v", err)
	}

	oldKey := "old private key"
	for _, name := range []string{"cert.pem", "chain.pem", "fullchain.pem", "privkey.pem"} {
		if err := os.WriteFile(filepath.Join(live, "shop.example.com", name), []byte(oldKey), 0600); err != nil {
			t.Fatalf("seed %s: %v", name, err)
		}
	}

	customCertTest = func(conf, path string) error { return errors.New("nginx -t failed") }
	if err := InstallCustomCertificate("webuser", "shop.example.com", cert, cert, key); err == nil {
		t.Fatal("want error when nginx test fails")
	}

	updated, err := os.ReadFile(conf)
	if err != nil || string(updated) != config {
		t.Errorf("config was not restored: %q, %v", updated, err)
	}
	keyData, err := os.ReadFile(filepath.Join(live, "shop.example.com", "privkey.pem"))
	if err != nil || string(keyData) != oldKey {
		t.Errorf("old key was not restored: %q, %v", keyData, err)
	}
}

func TestInstallCustomCertificateRejectsBadUsername(t *testing.T) {
	useCustomCertPaths(t)
	cert, key := testCertificate(t, "shop.example.com")

	if err := InstallCustomCertificate("bad;user", "shop.example.com", cert, cert, key); err == nil {
		t.Fatal("want error for invalid username")
	}
}

func TestCustomCertConfigReplacesMarkedBlock(t *testing.T) {
	config := "server {\n    listen 80;\n    server_name shop.example.com;\n}\n\n" +
		customCertStart + "\nold tls block\n" + customCertEnd + "\n"
	updated, changed, err := customCertConfig(config, "/live/shop.example.com")
	if err != nil || !changed {
		t.Fatalf("customCertConfig: changed=%v, err=%v", changed, err)
	}
	if strings.Contains(updated, "old tls block") {
		t.Errorf("old marked block must be removed:\n%s", updated)
	}
	if strings.Count(updated, customCertStart) != 1 {
		t.Errorf("want one marked block:\n%s", updated)
	}
	again, changed, err := customCertConfig(updated, "/live/shop.example.com")
	if err != nil || changed || again != updated {
		t.Errorf("second call must be stable: changed=%v, err=%v", changed, err)
	}
}
