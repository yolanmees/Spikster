package site

import "testing"

func TestValidateBuildCommand(t *testing.T) {
	for _, command := range []string{
		"npm run build",
		"php artisan optimize",
		"./build.sh --release",
	} {
		if err := validateBuildCommand(command); err != nil {
			t.Errorf("validateBuildCommand(%q) error = %v, want nil", command, err)
		}
	}

	for _, command := range []string{
		"",
		"npm install && npm run build",
		"npm run build; rm -rf /home",
		"npm run build | tee log",
		"$(whoami)",
		"npm run `whoami`",
		"npm run build\nrm -rf /home",
		"npm run 'build'",
	} {
		if err := validateBuildCommand(command); err == nil {
			t.Errorf("validateBuildCommand(%q) error = nil, want error", command)
		}
	}
}

func TestNormalizePublishDir(t *testing.T) {
	for input, want := range map[string]string{
		"dist":          "/dist",
		"/public/build": "/public/build",
		"public_html":   "/public_html",
	} {
		got, err := normalizePublishDir(input)
		if err != nil || got != want {
			t.Errorf("normalizePublishDir(%q) = %q, %v, want %q", input, got, err, want)
		}
	}

	for _, input := range []string{
		"",
		"/",
		"../etc",
		"dist/../etc",
		"dist;rm",
		"dist path",
		"/home/other",
	} {
		if _, err := normalizePublishDir(input); err == nil {
			t.Errorf("normalizePublishDir(%q) error = nil, want error", input)
		}
	}
}
