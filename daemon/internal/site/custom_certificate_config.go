package site

import (
	"errors"
	"strings"
)

const (
	customCertStart = "    # spikster-custom-cert-start"
	customCertEnd   = "    # spikster-custom-cert-end"
)

// customCertConfig adds a TLS server block that serves the imported
// certificate. The plain HTTP block is left alone so HTTP to HTTPS redirects
// and certbot challenges keep working. Existing marked blocks are replaced.
func customCertConfig(config, livePath string) (string, bool, error) {
	base := stripMarkedBlock(config, customCertStart, customCertEnd)
	serverName := ""
	for _, line := range strings.Split(base, "\n") {
		trimmed := strings.TrimSpace(line)
		if strings.HasPrefix(trimmed, "server_name ") {
			serverName = strings.TrimSuffix(strings.TrimPrefix(trimmed, "server_name "), ";")
			break
		}
	}
	if serverName == "" {
		return "", false, errors.New("nginx config has no server name")
	}
	block := customCertStart + "\n" +
		"server {\n" +
		"    listen 443 ssl;\n" +
		"    listen [::]:443 ssl;\n" +
		"    server_name " + serverName + ";\n" +
		"    ssl_certificate " + livePath + "/fullchain.pem;\n" +
		"    ssl_certificate_key " + livePath + "/privkey.pem;\n" +
		customCertEnd + "\n"
	updated := strings.TrimRight(base, "\n") + "\n\n" + block
	return updated, updated != config, nil
}
