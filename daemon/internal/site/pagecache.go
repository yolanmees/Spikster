package site

import (
	"fmt"
	"os"
	"strings"
)

const (
	pageCacheStart = "    # spikster-pagecache-start"
	pageCacheEnd   = "    # spikster-pagecache-end"
	pageCacheZone  = "/etc/nginx/conf.d/spikster-pagecache.conf"
	phpLocation    = "    location ~ \\.php$ {"
)

// pageCacheBlock builds the marked nginx lines placed inside the PHP
// location. Only fixed values and the validated site username are used, so
// panel input can never inject nginx syntax.
func pageCacheBlock(username string, ttl int) []string {
	return []string{
		pageCacheStart,
		fmt.Sprintf("    set $spikster_cache_key '%s|$scheme|$host|$uri|$is_args$args';", username),
		"    set $spikster_cache_bypass 0;",
		`    if ($http_cookie ~* "wordpress_logged_in|wp-postpass|comment_author") {`,
		"        set $spikster_cache_bypass 1;",
		"    }",
		"    fastcgi_cache spikster_page;",
		"    fastcgi_cache_key $spikster_cache_key;",
		"    fastcgi_cache_methods GET HEAD;",
		fmt.Sprintf("    fastcgi_cache_valid 200 %ds;", ttl),
		"    fastcgi_cache_bypass $spikster_cache_bypass;",
		"    fastcgi_no_cache $spikster_cache_bypass;",
		"    fastcgi_cache_use_stale error timeout updating;",
		"    add_header X-Spikster-Cache $upstream_cache_status always;",
		pageCacheEnd,
	}
}

// applyPageCache strips an older marked block and inserts the cache rules in
// every PHP location of the config. A site with cache off keeps a clean vhost.
func applyPageCache(config, username string, ttl int) (string, bool) {
	base := stripMarkedBlock(config, pageCacheStart, pageCacheEnd)
	if ttl == 0 {
		return base, base != config
	}

	rule := pageCacheBlock(username, ttl)
	lines := strings.Split(base, "\n")
	out := make([]string, 0, len(lines)+len(rule))
	for _, line := range lines {
		out = append(out, line)
		if strings.TrimSpace(line) == strings.TrimSpace(phpLocation) {
			out = append(out, rule...)
		}
	}

	result := strings.Join(out, "\n")
	return result, result != config
}

// ensurePageCacheZone writes the fixed shared fastcgi cache zone. The file
// never contains panel input.
func ensurePageCacheZone() error {
	content := "fastcgi_cache_path /var/cache/nginx/spikster levels=1:2 keys_zone=spikster_page:10m inactive=60m max_size=1g;\n"
	return os.WriteFile(pageCacheZone, []byte(content), 0644)
}

// SetPageCache validates the input, writes the block to every PHP location
// and restores the old config when nginx rejects the result.
func SetPageCache(username string, ttl int) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	if ttl < 0 || ttl > 86400 {
		return fmt.Errorf("invalid page cache TTL")
	}

	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}

	updated, changed := applyPageCache(string(data), username, ttl)
	if !changed {
		return nil
	}
	if err := ensurePageCacheZone(); err != nil {
		return err
	}
	if err := os.WriteFile(path, []byte(updated), 0644); err != nil {
		return err
	}
	if err := run("nginx", "-t"); err != nil {
		os.WriteFile(path, data, 0644)
		return fmt.Errorf("nginx config test failed: %w", err)
	}
	return reloadService("nginx")
}
