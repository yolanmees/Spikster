package email

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"net"
	"strings"
	"time"
)

// reputationZones are well known public blocklists. A fixed list keeps the
// lookup on allowlisted hosts, so panel input cannot become an arbitrary DNS
// query.
var reputationZones = []string{
	"zen.spamhaus.org",
	"b.barracudacentral.org",
	"bl.spamcop.net",
}

// ReputationResult is the answer from one blocklist.
type ReputationResult struct {
	Zone   string `json:"zone"`
	Listed bool   `json:"listed"`
	Error  string `json:"error,omitempty"`
}

// ReputationReport collects the answers for one mail server IP.
type ReputationReport struct {
	IP      string             `json:"ip"`
	Listed  bool               `json:"listed"`
	Results []ReputationResult `json:"results"`
}

// reverseIPv4 turns an IPv4 address into the label order used by DNS blocklists.
func reverseIPv4(ip string) (string, error) {
	parsed := net.ParseIP(ip)
	if parsed == nil || parsed.To4() == nil {
		return "", fmt.Errorf("invalid IPv4 address")
	}
	parts := strings.Split(parsed.To4().String(), ".")
	for i, j := 0, len(parts)-1; i < j; i, j = i+1, j-1 {
		parts[i], parts[j] = parts[j], parts[i]
	}

	return strings.Join(parts, "."), nil
}

type reputationLookup func(ctx context.Context, host string) ([]string, error)

// checkReputation queries each allowlisted zone. A zone answer means the IP is
// listed there. A missing answer means it is clean there.
func checkReputation(ip string, lookup reputationLookup) (ReputationReport, error) {
	reversed, err := reverseIPv4(ip)
	if err != nil {
		return ReputationReport{}, err
	}
	report := ReputationReport{IP: ip, Results: []ReputationResult{}}
	ctx, cancel := context.WithTimeout(context.Background(), 5*time.Second)
	defer cancel()

	for _, zone := range reputationZones {
		host := reversed + "." + zone
		addresses, err := lookup(ctx, host)
		if err != nil {
			var dnsErr *net.DNSError
			if !errors.As(err, &dnsErr) || !dnsErr.IsNotFound {
				report.Results = append(report.Results, ReputationResult{Zone: zone, Error: "lookup failed"})

				continue
			}
			addresses = nil
		}
		listed := len(addresses) > 0
		report.Results = append(report.Results, ReputationResult{Zone: zone, Listed: listed})
		if listed {
			report.Listed = true
		}
	}

	return report, nil
}

// IPReputation checks one mail server IP against the public blocklists and
// returns the report as JSON.
func IPReputation(ip string) (string, error) {
	resolver := net.DefaultResolver
	lookup := func(ctx context.Context, host string) ([]string, error) {
		return resolver.LookupHost(ctx, host)
	}
	report, err := checkReputation(ip, lookup)
	if err != nil {
		return "", err
	}
	encoded, err := json.Marshal(report)
	if err != nil {
		return "", err
	}

	return string(encoded), nil
}
