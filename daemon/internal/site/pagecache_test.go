package site

import (
	"strings"
	"testing"
)

const pageCacheVhost = `server {
    listen 80;
    server_name example.com;
    root /home/webuser/web/public;
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.4-fpm-webuser.sock;
    }
}

server {
    listen 443 ssl http2; # managed by Certbot
    server_name example.com;
    root /home/webuser/web/public;
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.4-fpm-webuser.sock;
    }
}
`

func TestPageCacheBlockUsesFixedNginxLines(t *testing.T) {
	block := strings.Join(pageCacheBlock("webuser", 300), "\n")
	for _, want := range []string{
		pageCacheStart,
		"fastcgi_cache spikster_page;",
		"fastcgi_cache_valid 200 300s;",
		"fastcgi_cache_bypass $spikster_cache_bypass;",
		"add_header X-Spikster-Cache $upstream_cache_status always;",
		pageCacheEnd,
	} {
		if !strings.Contains(block, want) {
			t.Errorf("block misses %q:\n%s", want, block)
		}
	}
	if !strings.Contains(block, "webuser|") {
		t.Errorf("block misses site key prefix:\n%s", block)
	}
}

func TestApplyPageCacheAddsRulesToEveryPhpLocation(t *testing.T) {
	got, changed := applyPageCache(pageCacheVhost, "webuser", 300)
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Count(got, pageCacheStart) != 2 {
		t.Fatalf("expected one cache block per PHP location, got:\n%s", got)
	}
	if strings.Count(got, "fastcgi_cache spikster_page;") != 2 {
		t.Fatalf("expected one cache directive per PHP location, got:\n%s", got)
	}
}

func TestApplyPageCacheIsIdempotent(t *testing.T) {
	once, _ := applyPageCache(pageCacheVhost, "webuser", 300)
	twice, changed := applyPageCache(once, "webuser", 300)
	if changed || twice != once {
		t.Fatalf("second save should not change the config:\n%s", twice)
	}
}

func TestApplyPageCacheReplacesOldTtl(t *testing.T) {
	first, _ := applyPageCache(pageCacheVhost, "webuser", 300)
	second, _ := applyPageCache(first, "webuser", 60)
	if strings.Contains(second, "300s") || !strings.Contains(second, "60s") {
		t.Fatalf("old TTL is still present:\n%s", second)
	}
}

func TestApplyPageCacheRemovesRules(t *testing.T) {
	enabled, _ := applyPageCache(pageCacheVhost, "webuser", 300)
	disabled, changed := applyPageCache(enabled, "webuser", 0)
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Contains(disabled, pageCacheStart) || strings.Contains(disabled, "fastcgi_cache spikster_page;") {
		t.Fatalf("markers or rules still present:\n%s", disabled)
	}
	if disabled != pageCacheVhost {
		t.Fatalf("config did not return to original:\n%s", disabled)
	}
}

func TestApplyPageCacheKeepsOtherDirectives(t *testing.T) {
	got, changed := applyPageCache(pageCacheVhost, "webuser", 300)
	if !changed {
		t.Fatal("expected config to change")
	}
	if !strings.Contains(got, "listen 443 ssl http2; # managed by Certbot") ||
		!strings.Contains(got, "fastcgi_pass unix:/run/php/php8.4-fpm-webuser.sock;") {
		t.Fatalf("existing directives were removed:\n%s", got)
	}
}
