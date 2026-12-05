package server

import (
	"errors"
	"strings"
	"testing"
)

func TestTestNginxConfigReturnsNginxOutput(t *testing.T) {
	original := nginxTestCommand
	defer func() { nginxTestCommand = original }()

	nginxTestCommand = func() ([]byte, error) {
		return []byte("nginx: configuration file /etc/nginx/nginx.conf test is successful\n"), nil
	}

	got, err := TestNginxConfig()
	if err != nil {
		t.Fatalf("TestNginxConfig() error = %v, want nil", err)
	}
	if got != "nginx: configuration file /etc/nginx/nginx.conf test is successful" {
		t.Fatalf("TestNginxConfig() = %q, want trimmed nginx output", got)
	}
}

func TestTestNginxConfigReportsBrokenConfig(t *testing.T) {
	original := nginxTestCommand
	defer func() { nginxTestCommand = original }()

	nginxTestCommand = func() ([]byte, error) {
		return []byte("nginx: [emerg] unknown directive"), errors.New("exit status 1")
	}

	got, err := TestNginxConfig()
	if err == nil || !strings.Contains(err.Error(), "unknown directive") {
		t.Fatalf("TestNginxConfig() error = %v, want nginx output", err)
	}
	if got != "nginx: [emerg] unknown directive" {
		t.Fatalf("TestNginxConfig() output = %q, want nginx output", got)
	}
}
