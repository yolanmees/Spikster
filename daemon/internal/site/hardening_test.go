package site

import (
	"strings"
	"testing"
)

func TestUsernameValidatedBeforeSideEffects(t *testing.T) {
	tests := []struct {
		name string
		fn   func(string) error
	}{
		{"Delete", func(u string) error { return Delete(Site{Username: u}) }},
		{"UpdatePHP", func(u string) error { return UpdatePHP(u, "8.2", "8.3") }},
		{"UpdateDomain", func(u string) error { return UpdateDomain(u, "old.com", "new.com") }},
		{"UpdateBasepath", func(u string) error { return UpdateBasepath(u, "public") }},
		{"EnableSSL", func(u string) error { return EnableSSL(u, "example.com") }},
		{"CreateAlias", func(u string) error { return CreateAlias(Alias{Username: u, Domain: "alias.example.com"}) }},
		{"UpdateUserPassword", func(u string) error { return UpdateUserPassword(u, "pass") }},
		{"UpdateDBPassword", func(u string) error { return UpdateDBPassword(u, "old", "new") }},
		{"UpdateSupervisor", func(u string) error { return UpdateSupervisor(u, "worker") }},
		{"WriteDeployScript", func(u string) error { return WriteDeployScript(u, "echo hi") }},
		{"ExecCommand", func(u string) error { _, err := ExecCommand(u, "id"); return err }},
		{"NodeAppCommand", func(u string) error {
			_, err := NodeAppCommand(u, "start", "app.js", "3000")
			return err
		}},
		{"PythonAppCommand", func(u string) error {
			_, err := PythonAppCommand(u, "start", "app.py", "8000")
			return err
		}},
		{"RubyAppCommand", func(u string) error {
			_, err := RubyAppCommand(u, "start", "config.ru", "9292")
			return err
		}},
		{"DotNetAppCommand", func(u string) error {
			_, err := DotNetAppCommand(u, "start", "app.dll", "5080")
			return err
		}},
		{"QueueWorkerConfigText", func(u string) error {
			_, err := QueueWorkerConfigText(u, "default", "1")
			return err
		}},
		{"WritePHPPool", func(u string) error { return WritePHPPool(Site{Username: u}) }},
		{"WriteCustomNginxConfig", func(u string) error { return WriteCustomNginxConfig(Site{Username: u}) }},
	}
	for _, tt := range tests {
		t.Run(tt.name, func(t *testing.T) {
			err := tt.fn("bad;user")
			if err == nil || !strings.Contains(err.Error(), "invalid username") {
				t.Fatalf("error = %v, want invalid username", err)
			}
		})
	}
}

func TestDomainValidatedBeforeSideEffects(t *testing.T) {
	tests := []struct {
		name string
		fn   func(string) error
	}{
		{"DeleteAlias", DeleteAlias},
		{"EnableAliasSSL", EnableAliasSSL},
		{"CreateAlias", func(d string) error {
			return CreateAlias(Alias{Username: "webuser", Domain: d})
		}},
		{"UpdateDomain", func(d string) error { return UpdateDomain("webuser", "old.com", d) }},
		{"EnableSSL", func(d string) error { return EnableSSL("webuser", d) }},
	}
	for _, tt := range tests {
		t.Run(tt.name, func(t *testing.T) {
			err := tt.fn("bad;domain")
			if err == nil || !strings.Contains(err.Error(), "invalid domain") {
				t.Fatalf("error = %v, want invalid domain", err)
			}
		})
	}
}

func TestPasswordInjectionRejected(t *testing.T) {
	err := UpdateUserPassword("webuser", "pass\nother:pass")
	if err == nil || !strings.Contains(err.Error(), "invalid password") {
		t.Errorf("UpdateUserPassword error = %v, want invalid password", err)
	}
	err = ResetSpiksterPassword("pass:other")
	if err == nil || !strings.Contains(err.Error(), "invalid password") {
		t.Errorf("ResetSpiksterPassword error = %v, want invalid password", err)
	}
}
