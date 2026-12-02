// Command socketclient sends one authenticated request to the daemon unix socket.
// It is only used by the nginx redirects end to end test.
package main

import (
	"encoding/json"
	"flag"
	"fmt"
	"io"
	"net"
	"os"
)

type response struct {
	Success bool   `json:"success"`
	Output  string `json:"output"`
	Error   string `json:"error,omitempty"`
}

func main() {
	socketPath := flag.String("socket", "/run/spikster/spikster.sock", "unix socket path")
	token := flag.String("token", "", "daemon token")
	action := flag.String("action", "", "daemon action")
	params := flag.String("params", "{}", "params as a JSON object")
	username := flag.String("username", "", "site username")
	redirects := flag.String("redirects", "", "redirects as a JSON string")
	flag.Parse()

	if *redirects != "" {
		encoded, err := json.Marshal(map[string]string{
			"username":  *username,
			"redirects": *redirects,
		})
		if err != nil {
			fmt.Fprintln(os.Stderr, "socketclient:", err)
			os.Exit(2)
		}
		*params = string(encoded)
	}

	if *token == "" || *action == "" || !json.Valid([]byte(*params)) {
		fmt.Fprintln(os.Stderr, "socketclient: need a token, action and valid params JSON")
		os.Exit(2)
	}

	conn, err := net.Dial("unix", *socketPath)
	if err != nil {
		fmt.Fprintln(os.Stderr, "socketclient:", err)
		os.Exit(1)
	}
	defer conn.Close()

	fmt.Fprintf(conn, "TOKEN %s\n", *token)
	fmt.Fprintf(conn, "{\"action\":%q,\"params\":%s}\n", *action, *params)

	var res response
	if err := json.NewDecoder(conn).Decode(&res); err != nil {
		fmt.Fprintln(os.Stderr, "socketclient:", err)
		os.Exit(1)
	}
	if res.Output != "" {
		io.WriteString(os.Stdout, res.Output+"\n")
	}
	if !res.Success {
		fmt.Fprintln(os.Stderr, res.Error)
		os.Exit(1)
	}
}
