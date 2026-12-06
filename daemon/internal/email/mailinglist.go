package email

import (
	"fmt"
	"strings"
)

// validateMailingList checks the list address and all member addresses before
// anything is written to the Postfix config.
func validateMailingList(address string, members []string) error {
	if err := validateEmail(address); err != nil {
		return err
	}
	if len(members) == 0 {
		return fmt.Errorf("mailing list needs at least one member")
	}
	if len(members) > 50 {
		return fmt.Errorf("mailing list has too many members")
	}
	seen := make(map[string]bool, len(members))
	for _, member := range members {
		if err := validateEmail(member); err != nil {
			return err
		}
		if strings.EqualFold(member, address) {
			return fmt.Errorf("mailing list cannot contain itself")
		}
		key := strings.ToLower(member)
		if seen[key] {
			return fmt.Errorf("duplicate mailing list member: %s", member)
		}
		seen[key] = true
	}
	return nil
}

// mailingListLine renders one Postfix virtual alias line for a list.
func mailingListLine(address string, members []string) (string, error) {
	if err := validateMailingList(address, members); err != nil {
		return "", err
	}
	return fmt.Sprintf("%s %s", address, strings.Join(members, ",")), nil
}

// CreateMailingList adds a virtual alias that delivers to every member.
func CreateMailingList(address string, members []string) error {
	line, err := mailingListLine(address, members)
	if err != nil {
		return err
	}
	if err := appendLine("/etc/postfix/virtual", line); err != nil {
		return err
	}
	if err := run("postmap", "/etc/postfix/virtual"); err != nil {
		return err
	}
	return run("systemctl", "reload", "postfix")
}

// DeleteMailingList removes the virtual alias for a list.
func DeleteMailingList(address string) error {
	if err := validateEmail(address); err != nil {
		return err
	}
	if err := removeLinesContaining("/etc/postfix/virtual", address+" "); err != nil {
		return err
	}
	if err := run("postmap", "/etc/postfix/virtual"); err != nil {
		return err
	}
	return run("systemctl", "reload", "postfix")
}
