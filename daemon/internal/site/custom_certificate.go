package site

import (
	"crypto/tls"
	"crypto/x509"
	"encoding/pem"
	"errors"
	"fmt"
	"os"
	"path/filepath"
	"strings"
)

// Paths, validation and reload are variables so tests can run without a real
// nginx or Let's Encrypt install.
var (
	customCertLiveDir      = "/etc/letsencrypt/live"
	customCertAvailableDir = "/etc/nginx/sites-available"
	customCertTest         = func(conf, livePath string) error { return run("nginx", "-t") }
	customCertReload       = func() error { return reloadService("nginx") }
)

var errNoServerName = errors.New("nginx config has no server name")

// validatePemBlock checks that the text contains exactly one PEM block of the
// requested type. It rejects trailing keys and stray text before any file is
// written, so a request cannot smuggle extra material into a certificate file.
func validatePemBlock(text, blockType string) ([]byte, error) {
	text = strings.TrimSpace(text)
	if text == "" || len(text) > 128*1024 {
		return nil, fmt.Errorf("%s is empty or too large", blockType)
	}

	block, rest := pem.Decode([]byte(text))
	if block == nil || block.Type != blockType {
		return nil, fmt.Errorf("expected one %s PEM block", blockType)
	}
	if len(strings.TrimSpace(string(rest))) != 0 {
		return nil, fmt.Errorf("%s must contain only one PEM block", blockType)
	}
	if len(block.Bytes) == 0 {
		return nil, fmt.Errorf("%s PEM block is empty", blockType)
	}

	return pem.EncodeToMemory(block), nil
}

func validatePrivateKey(text string) ([]byte, error) {
	key, err := validatePemBlock(text, "PRIVATE KEY")
	if err == nil {
		return key, nil
	}

	legacy, legacyErr := validatePemBlock(text, "RSA PRIVATE KEY")
	if legacyErr != nil {
		return nil, errors.New("expected one PRIVATE KEY or RSA PRIVATE KEY PEM block")
	}

	return legacy, nil
}

// validateCertificateChain checks the leaf, the chain and the key before any
// file is written. The leaf must match the domain and the key must belong to it.
func validateCertificateChain(certPEM, chainPEM, keyPEM, domain string) ([]byte, []byte, []byte, error) {
	if err := validateDomain(domain); err != nil {
		return nil, nil, nil, err
	}

	cert, err := validatePemBlock(certPEM, "CERTIFICATE")
	if err != nil {
		return nil, nil, nil, err
	}
	chain, err := validatePemBlock(chainPEM, "CERTIFICATE")
	if err != nil {
		return nil, nil, nil, err
	}
	key, err := validatePrivateKey(keyPEM)
	if err != nil {
		return nil, nil, nil, err
	}

	leaf, err := tls.X509KeyPair(cert, key)
	if err != nil {
		return nil, nil, nil, fmt.Errorf("certificate and key do not match: %w", err)
	}
	parsed, err := x509.ParseCertificate(leaf.Certificate[0])
	if err != nil {
		return nil, nil, nil, err
	}
	if err := parsed.VerifyHostname(domain); err != nil {
		return nil, nil, nil, fmt.Errorf("certificate does not cover %s: %w", domain, err)
	}

	return cert, chain, key, nil
}

// InstallCustomCertificate writes a user supplied certificate in a dedicated
// live directory. Validation and the nginx config test happen before the old
// files are replaced. A failed test or reload restores the previous files.
func InstallCustomCertificate(username, domain, certPEM, chainPEM, keyPEM string) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	cert, chain, key, err := validateCertificateChain(certPEM, chainPEM, keyPEM, domain)
	if err != nil {
		return err
	}

	path := filepath.Join(customCertLiveDir, domain)
	if err := os.MkdirAll(path, 0755); err != nil {
		return err
	}

	files := map[string][]byte{
		"fullchain.pem": append(append([]byte{}, cert...), chain...),
		"privkey.pem":   key,
		"chain.pem":     chain,
		"cert.pem":      cert,
	}
	names := []string{"cert.pem", "chain.pem", "fullchain.pem", "privkey.pem"}
	backup := make(map[string][]byte, len(names))
	for _, name := range names {
		data, err := os.ReadFile(filepath.Join(path, name))
		if err == nil {
			backup[name] = data
		} else if !os.IsNotExist(err) {
			return err
		}
	}
	written := make([]string, 0, len(names))
	restore := func() {
		for _, name := range written {
			file := filepath.Join(path, name)
			if old, ok := backup[name]; ok {
				os.WriteFile(file, old, 0600)
				continue
			}
			os.Remove(file)
		}
	}

	for _, name := range names {
		file := filepath.Join(path, name)
		if err := os.WriteFile(file, files[name], 0600); err != nil {
			restore()
			return err
		}
		written = append(written, name)
	}

	conf := filepath.Join(customCertAvailableDir, username+".conf")
	oldConf, err := os.ReadFile(conf)
	if err != nil {
		restore()
		return err
	}
	newConf, changed, err := customCertConfig(string(oldConf), path)
	if err != nil {
		restore()
		return err
	}
	if changed {
		if err := os.WriteFile(conf, []byte(newConf), 0644); err != nil {
			restore()
			return err
		}
	}

	rollback := func(err error) error {
		if changed {
			os.WriteFile(conf, oldConf, 0644)
		}
		restore()
		return err
	}

	if err := customCertTest(conf, path); err != nil {
		return rollback(fmt.Errorf("nginx config test failed: %w", err))
	}
	if err := customCertReload(); err != nil {
		return rollback(fmt.Errorf("nginx reload failed: %w", err))
	}
	return nil
}
