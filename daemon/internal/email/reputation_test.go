package email

import (
	"context"
	"fmt"
	"net"
	"strings"
	"testing"
)

func TestReverseIPv4(t *testing.T) {
	got, err := reverseIPv4("192.0.2.45")
	if err != nil || got != "45.2.0.192" {
		t.Errorf("reverseIPv4 = %q, %v, want 45.2.0.192", got, err)
	}
	for _, ip := range []string{"", "bad", "2001:db8::1", "192.0.2.1;cat"} {
		if _, err := reverseIPv4(ip); err == nil {
			t.Errorf("reverseIPv4(%q) accepted an invalid address", ip)
		}
	}
}

func TestCheckReputationUsesAllowlistedZones(t *testing.T) {
	hosts := []string{}
	lookup := func(_ context.Context, host string) ([]string, error) {
		hosts = append(hosts, host)
		if strings.HasSuffix(host, "b.barracudacentral.org") {
			return []string{"127.0.0.2"}, nil
		}

		return nil, &net.DNSError{IsNotFound: true}
	}

	report, err := checkReputation("192.0.2.45", lookup)
	if err != nil {
		t.Fatalf("checkReputation error = %v", err)
	}
	if !report.Listed || len(report.Results) != len(reputationZones) {
		t.Fatalf("report = %+v, want a listed result for each zone", report)
	}
	if len(hosts) != 3 || hosts[0] != "45.2.0.192.zen.spamhaus.org" {
		t.Errorf("lookup hosts = %v, want three reversed allowlisted names", hosts)
	}
	for i, result := range report.Results {
		if result.Zone != reputationZones[i] {
			t.Errorf("result %d zone = %q, want %q", i, result.Zone, reputationZones[i])
		}
		if result.Error != "" {
			t.Errorf("result %d error = %q, want none", i, result.Error)
		}
	}
	if report.Results[1].Zone != "b.barracudacentral.org" || !report.Results[1].Listed {
		t.Errorf("barracuda result = %+v, want listed", report.Results[1])
	}
	if report.Results[0].Listed {
		t.Errorf("spamhaus result = %+v, want clean on NXDOMAIN", report.Results[0])
	}
}

func TestCheckReputationShowsLookupErrors(t *testing.T) {
	lookup := func(_ context.Context, host string) ([]string, error) {
		return nil, fmt.Errorf("server failed")
	}

	report, err := checkReputation("192.0.2.45", lookup)
	if err != nil {
		t.Fatalf("checkReputation error = %v", err)
	}
	if report.Listed {
		t.Errorf("report marked IP as listed although lookups failed: %+v", report)
	}
	for _, result := range report.Results {
		if result.Error != "lookup failed" {
			t.Errorf("result = %+v, want a lookup failed message", result)
		}
	}
}

func TestCheckReputationRejectsInvalidIP(t *testing.T) {
	lookup := func(_ context.Context, host string) ([]string, error) {
		t.Errorf("lookup called with %q for an invalid IP", host)

		return nil, nil
	}
	if _, err := checkReputation("bad;host", lookup); err == nil {
		t.Error("checkReputation accepted an invalid IP")
	}
}
