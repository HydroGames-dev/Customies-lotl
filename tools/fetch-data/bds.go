package main

import (
	"archive/zip"
	"bufio"
	"context"
	"encoding/json"
	"errors"
	"flag"
	"fmt"
	"io"
	"net"
	"net/http"
	"os"
	"os/exec"
	"os/signal"
	"path/filepath"
	"regexp"
	"runtime"
	"sort"
	"strconv"
	"strings"
	"sync"
	"time"
)

const (
	// defaultBDSVersion is the release this tool was tested against. Its protocol must match gophertunnel's
	// (go.mod); update both together.
	defaultBDSVersion = "1.26.70.3"
	// downloadLinksAPI is what minecraft.net/download/server/bedrock reads its download links from.
	downloadLinksAPI = "https://net-secondary.web.minecraft-services.net/api/v1.0/download/links"
	eulaURL          = "https://www.minecraft.net/eula"
	privacyURL       = "https://go.microsoft.com/fwlink/?LinkId=521839"
	// minecraft.net closes connections from clients that do not look like a browser.
	browserUserAgent = "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36"
	stateFile        = "installed.json"
	// netherNetOnlyFrom is the first BDS release without RakNet. Its server.properties has no transport key, and
	// it listens only for NetherNet: signaling over HTTP on server-port (TCP) and WebRTC on server-udp-ports.
	netherNetOnlyFrom = "1.26.70"
)

// versionAtLeast compares dotted versions such as 1.26.66.1 and 1.26.70 number by number.
func versionAtLeast(version, minimum string) bool {
	a, b := strings.Split(version, "."), strings.Split(minimum, ".")
	for i := 0; i < len(a) || i < len(b); i++ {
		var x, y int
		if i < len(a) {
			x, _ = strconv.Atoi(a[i])
		}
		if i < len(b) {
			y, _ = strconv.Atoi(b[i])
		}
		if x != y {
			return x > y
		}
	}
	return true
}

// hasRakNet reports whether a BDS version still accepts RakNet clients.
func hasRakNet(version string) bool {
	return !versionAtLeast(version, netherNetOnlyFrom)
}

// transportFor returns the transport setup configures for a BDS version: the one asked for, or by default
// NetherNet from 1.26.70 and RakNet before, which works without an account on every older release.
func transportFor(version, asked string) (string, error) {
	switch {
	case asked == "":
		if hasRakNet(version) {
			return "raknet", nil
		}
		return "nethernet", nil
	case asked == "raknet" && !hasRakNet(version):
		return "", usageErrorf("BDS %s has no RakNet: from %s it accepts only NetherNet. Leave out --transport", version, netherNetOnlyFrom)
	}
	return asked, nil
}

// installState records the server that setup installed last, in <bds folder>/installed.json.
type installState struct {
	Version   string    `json:"version"`
	Platform  string    `json:"platform"`
	URL       string    `json:"url"`
	Path      string    `json:"path"`
	Transport string    `json:"transport"`
	Port      int       `json:"port"`
	Installed time.Time `json:"installed"`
}

func loadInstallState(dir string) (installState, error) {
	var st installState
	data, err := os.ReadFile(filepath.Join(dir, stateFile))
	if err != nil {
		return st, err
	}
	return st, json.Unmarshal(data, &st)
}

func cmdSetup(args []string) error {
	flags := newFlags("setup", "setup [--version 1.26.70.3|latest|preview] [--accept-eula] [flags]")
	version := flags.String("version", defaultBDSVersion, `BDS version, "latest" or "preview" (read from minecraft.net)`)
	dir := flags.String("dir", defaultPath("bds"), "folder for servers and downloads")
	platform := flags.String("platform", "", "win or linux (default: this computer's)")
	url := flags.String("url", "", "download from this URL instead of minecraft.net")
	zipFile := flags.String("zip", "", "install from a downloaded bedrock-server-*.zip instead of downloading")
	port := flags.Int("port", 19132, "server port (TCP signaling and UDP for NetherNet; RakNet's IPv6 uses port+1)")
	transport := flags.String("transport", "", "nethernet or raknet (default: nethernet from BDS "+netherNetOnlyFrom+", raknet before; "+netherNetOnlyFrom+" and later have no RakNet)")
	acceptEULA := flags.Bool("accept-eula", false, "accept the Minecraft EULA and Privacy Policy without asking")
	force := flags.Bool("force", false, "download again even if the zip is already in the downloads folder")
	positional, err := parseArgs(flags, args)
	if err != nil {
		return err
	}
	if len(positional) > 0 {
		return usageErrorf("unexpected argument %q", positional[0])
	}
	if *transport != "" && *transport != "raknet" && *transport != "nethernet" {
		return usageErrorf("--transport must be nethernet or raknet")
	}
	if *port < 1 || *port > 65534 {
		return usageErrorf("--port must be between 1 and 65534")
	}
	plat, err := resolvePlatform(*platform)
	if err != nil {
		return err
	}
	if err := confirmEULA(*acceptEULA); err != nil {
		return err
	}

	ctx, stop := signal.NotifyContext(context.Background(), os.Interrupt)
	defer stop()

	var zipPath string
	ver, link := *version, *url
	// A zip or URL names its version (bedrock-server-1.26.70.3.zip); an explicit exact --version wins.
	if source := *zipFile + *url; source != "" {
		explicit := false
		flags.Visit(func(f *flag.Flag) { explicit = explicit || f.Name == "version" })
		if !explicit || ver == "latest" || ver == "preview" {
			m := versionInName.FindStringSubmatch(filepath.Base(source))
			if m == nil {
				return usageErrorf("cannot read the version from %s: add --version", source)
			}
			ver = m[1]
		}
	}
	if *zipFile != "" {
		zipPath = *zipFile
		link = "file:" + zipPath
		if *transport, err = transportFor(ver, *transport); err != nil {
			return err
		}
	} else {
		if link == "" {
			if ver, link, err = resolveDownload(ctx, ver, plat); err != nil {
				return err
			}
		}
		if *transport, err = transportFor(ver, *transport); err != nil {
			return err
		}
		zipPath = filepath.Join(*dir, "downloads", fmt.Sprintf("bedrock-server-%s-%s.zip", ver, plat))
		if *force || !validZip(zipPath) {
			if link, err = download(ctx, link, ver, plat, *url != "", zipPath); err != nil {
				return err
			}
		} else {
			fmt.Printf("Using the downloaded %s\n", zipPath)
		}
	}

	serverDir := filepath.Join(*dir, ver)
	fmt.Printf("Installing BDS %s into %s\n", ver, serverDir)
	if err := extractZip(zipPath, serverDir); err != nil {
		return err
	}
	settings := map[string]string{
		"server-port":           strconv.Itoa(*port),
		"server-udp-ports":      strconv.Itoa(*port),
		"transport":             *transport,
		"online-mode":           "false",
		"allow-list":            "false",
		"enable-lan-visibility": "false",
	}
	if *transport == "raknet" {
		settings["server-portv6"] = strconv.Itoa(*port + 1)
	}
	if err := setProperties(filepath.Join(serverDir, "server.properties"), settings); err != nil {
		return err
	}
	st := installState{Version: ver, Platform: plat, URL: link, Path: ver, Transport: *transport, Port: *port, Installed: time.Now().UTC()}
	data, _ := json.MarshalIndent(st, "", "  ")
	if err := writeFile(filepath.Join(*dir, stateFile), append(data, '\n')); err != nil {
		return err
	}

	fmt.Printf("\nBDS %s is ready (%s transport, port %d, online-mode=false, allow-list=false).\n", ver, *transport, *port)
	if *transport == "nethernet" && hasRakNet(ver) {
		fmt.Println("If this server refuses the tool's identity (error code 37), run fetch with --auth.")
	}
	fmt.Println("Next: composer bds:fetch   (or: go run . fetch)")
	return nil
}

func resolvePlatform(p string) (string, error) {
	switch p {
	case "win", "windows":
		return "win", nil
	case "linux":
		return "linux", nil
	case "":
		switch runtime.GOOS {
		case "windows":
			return "win", nil
		case "linux":
			return "linux", nil
		}
		return "", fmt.Errorf("Mojang publishes BDS for Windows and Linux only, not %s. Run fetch with --address against a server on another machine", runtime.GOOS)
	}
	return "", usageErrorf("--platform must be win or linux")
}

func confirmEULA(accepted bool) error {
	if accepted {
		return nil
	}
	fmt.Printf("Bedrock Dedicated Server is Mojang's software. Downloading and running it means you agree to the\n"+
		"Minecraft End User License Agreement (%s)\nand the Privacy Policy (%s).\n", eulaURL, privacyURL)
	if !stdinIsTerminal() {
		return usageErrorf("add --accept-eula to agree (composer bds:setup -- --accept-eula)")
	}
	if answer := strings.ToLower(prompt("Do you agree? [y/N] ")); answer != "y" && answer != "yes" {
		return usageErrorf("setup stopped: the EULA was not accepted. Add --accept-eula to accept it without this question")
	}
	return nil
}

// resolveDownload returns the version and download URL. "latest" and "preview" ask minecraft.net's
// download links API; an exact version builds the release URL.
func resolveDownload(ctx context.Context, version, plat string) (string, string, error) {
	if version != "latest" && version != "preview" {
		if !regexp.MustCompile(`^[0-9]+(\.[0-9]+)+$`).MatchString(version) {
			return "", "", usageErrorf("--version %q is not a version such as %s, latest or preview", version, defaultBDSVersion)
		}
		return version, fmt.Sprintf("https://www.minecraft.net/bedrockdedicatedserver/bin-%s/bedrock-server-%s.zip", plat, version), nil
	}
	want := map[string]string{"win": "serverBedrockWindows", "linux": "serverBedrockLinux"}[plat]
	if version == "preview" {
		want = map[string]string{"win": "serverBedrockPreviewWindows", "linux": "serverBedrockPreviewLinux"}[plat]
	}
	req, err := http.NewRequestWithContext(ctx, http.MethodGet, downloadLinksAPI, nil)
	if err != nil {
		return "", "", err
	}
	req.Header.Set("User-Agent", browserUserAgent)
	resp, err := httpClient.Do(req)
	if err != nil {
		return "", "", fmt.Errorf("read the download links: %w", err)
	}
	defer resp.Body.Close()
	if resp.StatusCode != http.StatusOK {
		return "", "", fmt.Errorf("read the download links: %s %s", downloadLinksAPI, resp.Status)
	}
	var body struct {
		Result struct {
			Links []struct {
				DownloadType string `json:"downloadType"`
				DownloadURL  string `json:"downloadUrl"`
			} `json:"links"`
		} `json:"result"`
	}
	if err := json.NewDecoder(resp.Body).Decode(&body); err != nil {
		return "", "", fmt.Errorf("read the download links: %w", err)
	}
	for _, l := range body.Result.Links {
		if l.DownloadType != want {
			continue
		}
		m := versionInName.FindStringSubmatch(l.DownloadURL)
		if m == nil {
			return "", "", fmt.Errorf("cannot read the version from %s", l.DownloadURL)
		}
		fmt.Printf("minecraft.net lists BDS %s as %s\n", m[1], version)
		if m[1] != defaultBDSVersion {
			fmt.Printf("Note: this tool was tested with %s. A version with another protocol needs a gophertunnel that supports it.\n", defaultBDSVersion)
		}
		return m[1], l.DownloadURL, nil
	}
	return "", "", fmt.Errorf("minecraft.net lists no %s download", want)
}

// download saves the zip. When an exact version is not a release, it tries the preview folder.
func download(ctx context.Context, url, version, plat string, explicit bool, dest string) (string, error) {
	urls := []string{url}
	if !explicit && strings.Contains(url, "/bin-"+plat+"/") {
		urls = append(urls, strings.Replace(url, "/bin-"+plat+"/", "/bin-"+plat+"-preview/", 1))
	}
	var lastErr error
	for _, u := range urls {
		err := downloadFile(ctx, u, dest)
		if err == nil {
			return u, nil
		}
		lastErr = err
		if !errors.Is(err, errNotFound) {
			break
		}
	}
	return "", fmt.Errorf("download BDS %s: %w", version, lastErr)
}

var errNotFound = errors.New("not found")

// httpClient gives up when a server sends no response headers for a minute. The body may take longer.
var httpClient = func() *http.Client {
	t := http.DefaultTransport.(*http.Transport).Clone()
	t.ResponseHeaderTimeout = time.Minute
	return &http.Client{Transport: t}
}()

// versionInName finds the version in bedrock-server-1.26.70.3.zip or bedrock-server-1.26.70.3-linux.zip.
var versionInName = regexp.MustCompile(`bedrock-server-([0-9]+(?:\.[0-9]+)+)`)

func downloadFile(ctx context.Context, url, dest string) error {
	req, err := http.NewRequestWithContext(ctx, http.MethodGet, url, nil)
	if err != nil {
		return err
	}
	req.Header.Set("User-Agent", browserUserAgent)
	req.Header.Set("Accept", "*/*")
	req.Header.Set("Accept-Language", "en-US,en;q=0.9")
	fmt.Printf("Downloading %s\n", url)
	resp, err := httpClient.Do(req)
	if err != nil {
		return err
	}
	defer resp.Body.Close()
	if resp.StatusCode == http.StatusNotFound {
		return fmt.Errorf("%s: %w", url, errNotFound)
	}
	if resp.StatusCode != http.StatusOK {
		return fmt.Errorf("%s: %s", url, resp.Status)
	}
	if err := os.MkdirAll(filepath.Dir(dest), 0o755); err != nil {
		return err
	}
	part := dest + ".part"
	f, err := os.Create(part)
	if err != nil {
		return err
	}
	pr := &progressReader{r: resp.Body, total: resp.ContentLength, next: 10}
	_, err = io.Copy(f, pr)
	if cerr := f.Close(); err == nil {
		err = cerr
	}
	fmt.Println()
	if err != nil {
		_ = os.Remove(part)
		return err
	}
	if !validZip(part) {
		_ = os.Remove(part)
		return fmt.Errorf("%s did not return a zip file", url)
	}
	return os.Rename(part, dest)
}

type progressReader struct {
	r           io.Reader
	total, done int64
	next        int64
}

func (p *progressReader) Read(b []byte) (int, error) {
	n, err := p.r.Read(b)
	p.done += int64(n)
	if p.total > 0 {
		for pct := p.done * 100 / p.total; pct >= p.next && p.next <= 100; p.next += 10 {
			fmt.Printf(" %d%%", p.next)
		}
	}
	return n, err
}

func validZip(path string) bool {
	r, err := zip.OpenReader(path)
	if err != nil {
		return false
	}
	defer r.Close()
	for _, f := range r.File {
		if f.Name == "bedrock_server" || f.Name == "bedrock_server.exe" {
			return true
		}
	}
	return false
}

// preservedFiles keep the user's edits when a server is installed again, as Mojang's update notes advise.
var preservedFiles = map[string]bool{"server.properties": true, "allowlist.json": true, "permissions.json": true}

func extractZip(zipPath, dest string) error {
	r, err := zip.OpenReader(zipPath)
	if err != nil {
		return fmt.Errorf("open %s: %w", zipPath, err)
	}
	defer r.Close()
	root, err := filepath.Abs(dest)
	if err != nil {
		return err
	}
	for _, f := range r.File {
		target := filepath.Join(root, filepath.FromSlash(f.Name))
		if target != root && !strings.HasPrefix(target, root+string(os.PathSeparator)) {
			return fmt.Errorf("%s holds a path outside the folder: %s", zipPath, f.Name)
		}
		if f.FileInfo().IsDir() {
			if err := os.MkdirAll(target, 0o755); err != nil {
				return err
			}
			continue
		}
		if preservedFiles[f.Name] {
			if _, err := os.Stat(target); err == nil {
				continue
			}
		}
		if err := extractEntry(f, target); err != nil {
			return err
		}
	}
	return nil
}

func extractEntry(f *zip.File, target string) error {
	if err := os.MkdirAll(filepath.Dir(target), 0o755); err != nil {
		return err
	}
	src, err := f.Open()
	if err != nil {
		return err
	}
	defer src.Close()
	mode := os.FileMode(0o644)
	if f.Name == "bedrock_server" || f.Mode()&0o111 != 0 {
		mode = 0o755
	}
	dst, err := os.OpenFile(target, os.O_CREATE|os.O_WRONLY|os.O_TRUNC, mode)
	if err != nil {
		return err
	}
	if _, err := io.Copy(dst, src); err != nil {
		dst.Close()
		return err
	}
	if err := dst.Close(); err != nil {
		return err
	}
	return os.Chmod(target, mode)
}

// readProperties reads key=value lines from server.properties.
func readProperties(path string) (map[string]string, error) {
	data, err := os.ReadFile(path)
	if err != nil {
		return nil, err
	}
	props := map[string]string{}
	for _, line := range strings.Split(string(data), "\n") {
		line = strings.TrimSpace(line)
		if line == "" || strings.HasPrefix(line, "#") {
			continue
		}
		if k, v, ok := strings.Cut(line, "="); ok {
			props[strings.TrimSpace(k)] = strings.TrimSpace(v)
		}
	}
	return props, nil
}

// setProperties changes keys in server.properties in place, keeping comments and line endings, and adds
// keys that are missing.
func setProperties(path string, settings map[string]string) error {
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}
	text := string(data)
	newline := "\n"
	if strings.Contains(text, "\r\n") {
		newline = "\r\n"
	}
	lines := strings.Split(strings.ReplaceAll(text, "\r\n", "\n"), "\n")
	done := map[string]bool{}
	for i, line := range lines {
		trimmed := strings.TrimSpace(line)
		if strings.HasPrefix(trimmed, "#") {
			continue
		}
		k, _, ok := strings.Cut(trimmed, "=")
		if v, want := settings[strings.TrimSpace(k)]; ok && want {
			lines[i] = strings.TrimSpace(k) + "=" + v
			done[strings.TrimSpace(k)] = true
		}
	}
	for len(lines) > 0 && lines[len(lines)-1] == "" {
		lines = lines[:len(lines)-1]
	}
	keys := make([]string, 0, len(settings))
	for k := range settings {
		keys = append(keys, k)
	}
	sort.Strings(keys)
	for _, k := range keys {
		if !done[k] {
			lines = append(lines, k+"="+settings[k])
		}
	}
	return os.WriteFile(path, []byte(strings.Join(lines, newline)+newline), 0o644)
}

// serverFor finds the installed server: --version picks <dir>/<version>, otherwise installed.json says.
func serverFor(dir, version string) (string, string, error) {
	if version == "" {
		st, err := loadInstallState(dir)
		if err != nil {
			if errors.Is(err, os.ErrNotExist) {
				return "", "", fmt.Errorf("no BDS is installed in %s: run setup first (composer bds:setup)", dir)
			}
			return "", "", err
		}
		version = st.Version
		dir = filepath.Join(dir, st.Path)
	} else {
		dir = filepath.Join(dir, version)
	}
	if _, err := os.Stat(filepath.Join(dir, bdsExecutable())); err != nil {
		return "", "", fmt.Errorf("BDS %s is not installed in %s: run setup --version %s", version, dir, version)
	}
	return dir, version, nil
}

func bdsExecutable() string {
	if runtime.GOOS == "windows" {
		return "bedrock_server.exe"
	}
	return "bedrock_server"
}

func bdsCommand(dir string) *exec.Cmd {
	exe, _ := filepath.Abs(filepath.Join(dir, bdsExecutable()))
	cmd := exec.Command(exe)
	cmd.Dir = dir
	cmd.Env = os.Environ()
	if runtime.GOOS == "linux" {
		// The Linux server loads libraries from its own folder.
		cmd.Env = append(cmd.Env, "LD_LIBRARY_PATH=.")
	}
	return cmd
}

func cmdRun(args []string) error {
	flags := newFlags("run", "run [--version VERSION] [--dir DIR]")
	dir := flags.String("dir", defaultPath("bds"), "folder setup installed servers into")
	version := flags.String("version", "", "installed version to run (default: the last one set up)")
	positional, err := parseArgs(flags, args)
	if err != nil {
		return err
	}
	if len(positional) > 0 {
		return usageErrorf("unexpected argument %q", positional[0])
	}
	serverDir, ver, err := serverFor(*dir, *version)
	if err != nil {
		return err
	}
	props, _ := readProperties(filepath.Join(serverDir, "server.properties"))
	fmt.Printf("Starting BDS %s (%s transport, port %s). Type \"stop\" to shut it down.\n", ver, props["transport"], props["server-port"])
	cmd := bdsCommand(serverDir)
	cmd.Stdin, cmd.Stdout, cmd.Stderr = os.Stdin, os.Stdout, os.Stderr
	// Ctrl+C reaches the server too; it shuts down by itself, so this process only waits for it.
	signals := make(chan os.Signal, 1)
	signal.Notify(signals, os.Interrupt)
	defer signal.Stop(signals)
	return cmd.Run()
}

// bdsServer is a BDS process started by fetch.
type bdsServer struct {
	cmd     *exec.Cmd
	stdin   io.WriteCloser
	started chan struct{}
	done    chan struct{}
	waitErr error

	mu     sync.Mutex
	tail   []string
	errors []string
}

func startServer(dir string, echo bool) (*bdsServer, error) {
	cmd := bdsCommand(dir)
	stdin, err := cmd.StdinPipe()
	if err != nil {
		return nil, err
	}
	stdout, err := cmd.StdoutPipe()
	if err != nil {
		return nil, err
	}
	cmd.Stderr = cmd.Stdout
	if err := cmd.Start(); err != nil {
		return nil, fmt.Errorf("start %s: %w", cmd.Path, err)
	}
	s := &bdsServer{cmd: cmd, stdin: stdin, started: make(chan struct{}), done: make(chan struct{})}
	go func() {
		var once sync.Once
		scanner := bufio.NewScanner(stdout)
		scanner.Buffer(make([]byte, 64*1024), 1024*1024)
		for scanner.Scan() {
			line := scanner.Text()
			s.mu.Lock()
			s.tail = append(s.tail, line)
			if len(s.tail) > 30 {
				s.tail = s.tail[1:]
			}
			if strings.Contains(line, "ERROR") && len(s.errors) < 10 {
				s.errors = append(s.errors, line)
			}
			s.mu.Unlock()
			if echo {
				fmt.Println("[bds]", line)
			}
			if strings.Contains(line, "Server started.") {
				once.Do(func() { close(s.started) })
			}
		}
		_, _ = io.Copy(io.Discard, stdout)
		s.waitErr = cmd.Wait()
		close(s.done)
	}()
	return s, nil
}

// output returns the server's error lines and its last lines, for messages about a failed start.
func (s *bdsServer) output() string {
	s.mu.Lock()
	defer s.mu.Unlock()
	lines := append([]string(nil), s.errors...)
	last := s.tail
	if len(last) > 8 {
		last = last[len(last)-8:]
	}
	for _, l := range last {
		if !strings.Contains(l, "ERROR") {
			lines = append(lines, l)
		}
	}
	text := "  " + strings.Join(lines, "\n  ")
	if strings.Contains(text, "may be in use") {
		text += "\nThe port is busy. Stop the other server (composer bds:run?) or fetch from it with --address."
	}
	return text
}

func (s *bdsServer) waitStarted(ctx context.Context, timeout time.Duration) error {
	select {
	case <-s.started:
		return nil
	case <-s.done:
		return fmt.Errorf("BDS stopped before it started (%v). Its last output:\n%s", s.waitErr, s.output())
	case <-time.After(timeout):
		return fmt.Errorf("BDS did not start within %s. Its last output:\n%s", timeout, s.output())
	case <-ctx.Done():
		return ctx.Err()
	}
}

// stop sends the stop command and waits; after 30 seconds it kills the server.
func (s *bdsServer) stop() {
	select {
	case <-s.done:
		return
	default:
	}
	fmt.Println("Stopping BDS")
	_, _ = io.WriteString(s.stdin, "stop\n")
	select {
	case <-s.done:
	case <-time.After(30 * time.Second):
		fmt.Fprintln(os.Stderr, "BDS did not stop within 30 seconds; killing it")
		_ = s.cmd.Process.Kill()
		<-s.done
	}
}

// waitListening waits until address accepts TCP connections, for NetherNet's signaling endpoint.
func (s *bdsServer) waitListening(ctx context.Context, address string, timeout time.Duration) error {
	deadline := time.Now().Add(timeout)
	for {
		conn, err := (&net.Dialer{Timeout: time.Second}).DialContext(ctx, "tcp", address)
		if err == nil {
			_ = conn.Close()
			return nil
		}
		select {
		case <-s.done:
			return fmt.Errorf("BDS stopped before it accepted connections (%v). Its last output:\n%s", s.waitErr, s.output())
		case <-ctx.Done():
			return ctx.Err()
		case <-time.After(250 * time.Millisecond):
		}
		if time.Now().After(deadline) {
			return fmt.Errorf("BDS did not accept connections on %s within %s. Its last output:\n%s", address, timeout, s.output())
		}
	}
}
