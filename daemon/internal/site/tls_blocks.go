package site

import "strings"

// serverBlock marks a TLS server block in an nginx config. serverName is -1
// when the block has no server_name line and cannot hold a marked rule.
type serverBlock struct {
	start      int
	end        int
	serverName int
}

// tlsServerBlocks finds server blocks that listen on TLS port 443. Plain HTTP
// blocks are left alone so rules never leak into a port 80 vhost.
func tlsServerBlocks(config string) []serverBlock {
	lines := strings.Split(config, "\n")
	blocks := make([]serverBlock, 0)
	for i := 0; i < len(lines); i++ {
		if strings.TrimSpace(lines[i]) != "server {" {
			continue
		}

		depth := 0
		tls := false
		serverName := -1
		end := i
		for ; end < len(lines); end++ {
			trimmed := strings.TrimSpace(lines[end])
			lower := strings.ToLower(trimmed)
			if depth == 1 {
				if strings.HasPrefix(lower, "listen ") && strings.Contains(lower, "443") && strings.Contains(lower, "ssl") {
					tls = true
				}
				if serverName < 0 && strings.HasPrefix(trimmed, "server_name ") {
					serverName = end
				}
			}
			depth += strings.Count(lines[end], "{") - strings.Count(lines[end], "}")
			if depth <= 0 {
				break
			}
		}

		if tls {
			blocks = append(blocks, serverBlock{start: i, end: end, serverName: serverName})
		}
		i = end
	}
	return blocks
}

// stripMarkedBlock removes a previously written marked block so updates stay
// repeatable and a disabled site keeps clean nginx config.
func stripMarkedBlock(config, startMarker, endMarker string) string {
	lines := strings.Split(config, "\n")
	cleaned := make([]string, 0, len(lines))
	skip := false
	for _, line := range lines {
		trimmed := strings.TrimSpace(line)
		if trimmed == strings.TrimSpace(startMarker) {
			skip = true
			continue
		}
		if skip {
			if trimmed == strings.TrimSpace(endMarker) {
				skip = false
			}
			continue
		}
		cleaned = append(cleaned, line)
	}
	return strings.Join(cleaned, "\n")
}

// insertInTlsBlocks adds a marked rule just after server_name in every TLS
// server block. Blocks are updated from the bottom up so line indexes stay
// valid. Certbot may rewrite TLS blocks later, and the markers make the next
// update replace its own rule.
func insertInTlsBlocks(config, startMarker, rule, endMarker string) string {
	lines := strings.Split(config, "\n")
	blocks := tlsServerBlocks(config)
	for i := len(blocks) - 1; i >= 0; i-- {
		b := blocks[i]
		if b.serverName < 0 {
			continue
		}
		updated := make([]string, 0, len(lines)+3)
		updated = append(updated, lines[:b.serverName+1]...)
		updated = append(updated, startMarker, rule, endMarker)
		updated = append(updated, lines[b.serverName+1:]...)
		lines = updated
	}
	return strings.Join(lines, "\n")
}
