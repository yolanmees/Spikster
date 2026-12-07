package server

import (
	"bufio"
	"encoding/json"
	"fmt"
	"os/exec"
	"strings"
)

// SecurityUpdate is one pending package update shown in the panel.
type SecurityUpdate struct {
	Package  string `json:"package"`
	Version  string `json:"version"`
	Origin   string `json:"origin"`
	Security bool   `json:"security"`
}

// SecurityUpdateList is the JSON payload returned to the panel.
type SecurityUpdateList struct {
	Updates       []SecurityUpdate `json:"updates"`
	Total         int              `json:"total"`
	SecurityCount int              `json:"security_count"`
}

// parseAptUpgradable reads `apt list --upgradable` output. The first line is a
// header. Each package line starts with "name/origin" and then the new version.
func parseAptUpgradable(output string) []SecurityUpdate {
	updates := make([]SecurityUpdate, 0)
	scanner := bufio.NewScanner(strings.NewReader(output))
	lineNo := 0

	for scanner.Scan() {
		lineNo++
		if lineNo == 1 {
			continue
		}

		fields := strings.Fields(scanner.Text())
		if len(fields) < 2 {
			continue
		}

		nameField := fields[0]
		name, origin, found := strings.Cut(nameField, "/")
		if !found || name == "" {
			continue
		}
		if err := validate(name); err != nil {
			continue
		}

		updates = append(updates, SecurityUpdate{
			Package:  truncate(name, 240),
			Version:  truncate(fields[1], 240),
			Origin:   truncate(origin, 240),
			Security: strings.Contains(strings.ToLower(origin), "security"),
		})
	}

	return updates
}

// SecurityUpdatesJSON returns pending package updates as JSON. The command is
// read only and needs no root rights.
func SecurityUpdatesJSON() (string, error) {
	out, err := exec.Command("apt", "list", "--upgradable").Output()
	if err != nil {
		return "", fmt.Errorf("list security updates: %w", err)
	}

	updates := parseAptUpgradable(string(out))
	securityCount := 0
	for _, update := range updates {
		if update.Security {
			securityCount++
		}
	}

	data, err := json.Marshal(SecurityUpdateList{
		Updates:       updates,
		Total:         len(updates),
		SecurityCount: securityCount,
	})
	if err != nil {
		return "", fmt.Errorf("marshal security updates: %w", err)
	}

	return string(data), nil
}
