package site

import (
	"strings"
	"testing"
)

const redirectsVhost = `server {
    listen 80;
    server_name example.com;
    root /home/webuser/web/public;
}
`

func TestApplyRedirectsAddsExactAndWildcardRules(t *testing.T) {
	rules := []RedirectRule{
		{Source: "/old", Target: "/new", Type: 301},
		{Source: "/blog*", Target: "https://example.org/articles", Type: 302},
	}

	got, changed := applyRedirects(redirectsVhost, rules)
	if !changed {
		t.Fatal("expected config to change")
	}
	for _, want := range []string{
		redirectsStart,
		redirectsEnd,
		"location = /old { return 301 /new$is_args$args; }",
		"location ~ ^/blog(?<spikster_rest>.*)$ { return 302 https://example.org/articles$spikster_rest$is_args$args; }",
	} {
		if !strings.Contains(got, want) {
			t.Fatalf("missing %q in config:\n%s", want, got)
		}
	}
	if strings.Index(got, "server_name example.com;") > strings.Index(got, redirectsStart) {
		t.Fatalf("redirect block must follow server_name:\n%s", got)
	}
	if strings.Index(got, redirectsEnd) > strings.LastIndex(got, "}") {
		t.Fatalf("redirect block must stay inside the server block:\n%s", got)
	}
	if !strings.Contains(got, "root /home/webuser/web/public;") {
		t.Fatalf("existing directive was lost:\n%s", got)
	}
}

func TestApplyRedirectsAddsBlockToTlsServer(t *testing.T) {
	config := redirectsVhost + `server {
    listen 443 ssl;
    server_name example.com;
    root /home/webuser/web/public;
}
`
	got, _ := applyRedirects(config, []RedirectRule{{Source: "/a", Target: "/b", Type: 301}})
	if strings.Count(got, redirectsStart) != 2 {
		t.Fatalf("expected a block in both server blocks:\n%s", got)
	}
}

func TestApplyRedirectsIsIdempotent(t *testing.T) {
	rules := []RedirectRule{{Source: "/a", Target: "/b", Type: 301}}
	once, _ := applyRedirects(redirectsVhost, rules)
	twice, changed := applyRedirects(once, rules)
	if changed || twice != once {
		t.Fatalf("second apply should not change the config:\n%s", twice)
	}
	if strings.Count(twice, redirectsStart) != 1 {
		t.Fatalf("expected one marked block:\n%s", twice)
	}
}

func TestApplyRedirectsReplacesBlock(t *testing.T) {
	first, _ := applyRedirects(redirectsVhost, []RedirectRule{{Source: "/a", Target: "/b", Type: 301}})
	second, changed := applyRedirects(first, []RedirectRule{{Source: "/c", Target: "/d", Type: 302}})
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Contains(second, "location = /a") || !strings.Contains(second, "location = /c") {
		t.Fatalf("old redirect still present:\n%s", second)
	}
}

func TestApplyRedirectsRemovesBlock(t *testing.T) {
	enabled, _ := applyRedirects(redirectsVhost, []RedirectRule{{Source: "/a", Target: "/b", Type: 301}})
	disabled, changed := applyRedirects(enabled, nil)
	if !changed || disabled != redirectsVhost {
		t.Fatalf("config did not return to original:\n%s", disabled)
	}
}

func TestParseRedirects(t *testing.T) {
	raw := `[{"source":"/old","target":"/new","type":301},{"source":"/blog*","target":"https://example.org/articles","type":302}]`
	rules, err := ParseRedirects(raw)
	if err != nil {
		t.Fatalf("unexpected error: %v", err)
	}
	if len(rules) != 2 || rules[0].Source != "/old" || rules[1].Type != 302 {
		t.Fatalf("rules = %+v", rules)
	}

	empty, err := ParseRedirects("[]")
	if err != nil || len(empty) != 0 {
		t.Fatalf("empty input = %v, %v", empty, err)
	}
}

func TestParseRedirectsRejectsUnsafeValues(t *testing.T) {
	cases := []struct {
		name string
		raw  string
		want string
	}{
		{"source injection", `[{"source":"/old; return 200","target":"/new","type":301}]`, "invalid redirect source"},
		{"target injection", `[{"source":"/old","target":"/new; rm -rf /","type":301}]`, "invalid redirect target"},
		{"query in target", `[{"source":"/old","target":"/new?a=1","type":301}]`, "invalid redirect target"},
		{"wildcard in middle", `[{"source":"/old*path","target":"/new","type":301}]`, "invalid redirect source"},
		{"bad type", `[{"source":"/old","target":"/new","type":307}]`, "invalid redirect type"},
		{"duplicate source", `[{"source":"/old","target":"/a","type":301},{"source":"/old","target":"/b","type":302}]`, "duplicate redirect source"},
		{"too many", "[" + strings.Repeat(`{"source":"/a","target":"/b","type":301},`, 50) + `{"source":"/last","target":"/b","type":301}]`, "too many redirect rules"},
	}

	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			_, err := ParseRedirects(tc.raw)
			if err == nil || !strings.Contains(err.Error(), tc.want) {
				t.Fatalf("ParseRedirects error = %v, want %q", err, tc.want)
			}
		})
	}
}
