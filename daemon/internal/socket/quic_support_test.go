package socket

import (
	"encoding/json"
	"os"
	"path/filepath"
	"testing"
)

func TestDispatchNginxQuicSupport(t *testing.T) {
	dir := t.TempDir()
	fakeNginx := "#!/bin/sh\nprintf '%s\\n' 'nginx version: nginx/1.27.0' 'configure arguments: --with-http_v3_module'\n"
	if err := os.WriteFile(filepath.Join(dir, "nginx"), []byte(fakeNginx), 0o755); err != nil {
		t.Fatalf("write fake nginx: %v", err)
	}
	t.Setenv("PATH", dir)

	out, err := dispatch(Request{Action: "nginx.quic-support"})
	if err != nil {
		t.Fatalf("dispatch(nginx.quic-support) error = %v", err)
	}

	var payload struct {
		Supported bool `json:"supported"`
	}
	if err := json.Unmarshal([]byte(out), &payload); err != nil {
		t.Fatalf("unmarshal %q: %v", out, err)
	}
	if !payload.Supported {
		t.Fatalf("dispatch output = %s, want supported true", out)
	}
}

func TestDispatchNginxQuicSupportFailsClosed(t *testing.T) {
	t.Setenv("PATH", t.TempDir())

	out, err := dispatch(Request{Action: "nginx.quic-support"})
	if err != nil {
		t.Fatalf("dispatch(nginx.quic-support) error = %v", err)
	}

	var payload struct {
		Supported bool `json:"supported"`
	}
	if err := json.Unmarshal([]byte(out), &payload); err != nil {
		t.Fatalf("unmarshal %q: %v", out, err)
	}
	if payload.Supported {
		t.Fatalf("dispatch output = %s, want supported false", out)
	}
}
