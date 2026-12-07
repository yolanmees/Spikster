package site

import (
	"strings"
	"testing"
)

func TestValidatePHPSettingsAcceptsSafeValues(t *testing.T) {
	s := Site{
		PHPMemoryLimit:   "512M",
		PHPUploadMaxSize: "64m",
		PHPPostMaxSize:   "64M",
		PHPMaxExecTime:   "300",
		PHPMaxInputVars:  "3000",
	}
	if err := ValidatePHPSettings(s); err != nil {
		t.Fatalf("ValidatePHPSettings() error = %v", err)
	}

	if err := ValidatePHPSettings(Site{}); err != nil {
		t.Fatalf("ValidatePHPSettings(empty) error = %v", err)
	}
}

func TestValidatePHPSettingsRejectsInjection(t *testing.T) {
	tests := []struct {
		name string
		site Site
		want string
	}{
		{"memory", Site{PHPMemoryLimit: "512M; deny all;"}, "invalid PHP memory_limit"},
		{"upload", Site{PHPUploadMaxSize: "1G\nfoo"}, "invalid PHP upload_max_filesize"},
		{"post", Site{PHPPostMaxSize: "$post"}, "invalid PHP post_max_size"},
		{"execution", Site{PHPMaxExecTime: "300s"}, "invalid PHP max_execution_time"},
		{"input", Site{PHPMaxInputVars: "3 000"}, "invalid PHP max_input_vars"},
	}
	for _, tt := range tests {
		t.Run(tt.name, func(t *testing.T) {
			err := ValidatePHPSettings(tt.site)
			if err == nil || !strings.Contains(err.Error(), tt.want) {
				t.Fatalf("ValidatePHPSettings() error = %v, want %q", err, tt.want)
			}
		})
	}
}
