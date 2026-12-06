package email

import (
	"strings"
	"testing"
)

func TestDavConfigEnablesCaldavAndCarddav(t *testing.T) {
	config := davConfigText()
	for _, needle := range []string{
		davConfigMarker,
		"caldav",
		"carddav",
		"protocol http",
		"inet_listener http",
		davMaildirRoot,
	} {
		if !strings.Contains(config, needle) {
			t.Errorf("dav config missing %q", needle)
		}
	}
}

func TestDavConfigUsesOwnFile(t *testing.T) {
	if davConfigPath == aclConfigPath {
		t.Fatal("dav config must not share the acl config file")
	}
	if !strings.Contains(davConfigPath, "conf.d/") {
		t.Fatalf("dav config path %q is not a Dovecot conf.d file", davConfigPath)
	}
}
