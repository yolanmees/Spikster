package server

import (
	"fmt"
	"os/exec"
	"strings"
)

// RdpPort is the only port this firewall action may open.
const RdpPort = "3389"

// FirewallAllowRdp opens the fixed RDP port in ufw.
// The port is not taken from the caller. There is no shell, so no argument can
// turn this into another command. ufw must be active on the managed server.
func FirewallAllowRdp() error {
	return firewallAllow(realUFW)
}

func firewallAllow(run func(...string) ([]byte, error)) error {
	out, err := run("ufw", "allow", "from", "any", "to", "any", "port", RdpPort, "proto", "tcp")
	if err != nil {
		return fmt.Errorf("ufw allow %s/tcp: %s", RdpPort, strings.TrimSpace(string(out)))
	}
	return nil
}

func realUFW(args ...string) ([]byte, error) {
	return exec.Command(args[0], args[1:]...).CombinedOutput()
}
