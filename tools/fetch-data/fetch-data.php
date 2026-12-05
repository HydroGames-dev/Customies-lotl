<?php
declare(strict_types=1);

// Usage: php tools/fetch-data/fetch-data.php COMMAND [ARGS]
//        php tools/fetch-data/fetch-data.php --go GO-ARGS   (runs go in this folder, e.g. --go test ./...)
//
// Composer's bds:* and nbt:* scripts call this file. It builds the Go tool in this folder into bin/ when the
// binary is missing or older than the sources, then runs it with FETCH_DATA_HOME set to this folder, so the
// server (bds/), the snapshots (data/) and the sign-in (token.tok) stay here whatever folder you run it from.
// File arguments are read relative to the folder you run it from.
//
// Needs Go 1.25 or later (https://go.dev/dl/). Set GO to use a go binary that is not on PATH.

const GO_HELP = 'Install Go 1.25 or later from https://go.dev/dl/, or set GO to the path of the go binary.';

$toolDir = __DIR__;
$windows = PHP_OS_FAMILY === 'Windows';
$args = array_slice($argv, 1);

$go = findExecutable(getenv('GO') ?: 'go', $windows);
if($args !== [] && $args[0] === '--go'){
	if($go === null){
		fwrite(STDERR, "Go was not found. " . GO_HELP . "\n");
		exit(1);
	}
	exit(run(array_merge([$go], array_slice($args, 1)), $toolDir));
}

$exe = $toolDir . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'fetch-data' . ($windows ? '.exe' : '');
$newest = 0;
foreach(array_merge(glob($toolDir . '/*.go') ?: [], [$toolDir . '/go.mod', $toolDir . '/go.sum']) as $source){
	if(!str_ends_with($source, '_test.go') && is_file($source)){
		$newest = max($newest, (int) filemtime($source));
	}
}
clearstatcache();
if(!is_file($exe) || (int) filemtime($exe) < $newest){
	if($go === null){
		fwrite(STDERR, "Go was not found, and tools/fetch-data needs it to build. " . GO_HELP . "\n");
		exit(1);
	}
	fwrite(STDERR, "Building tools/fetch-data (first run, or the sources changed)...\n");
	$code = run([$go, 'build', '-o', $exe, '.'], $toolDir);
	if($code !== 0){
		fwrite(STDERR, "The build failed. tools/fetch-data needs Go 1.25 or later; 'go version' shows yours.\n");
		exit($code);
	}
}

exit(run(array_merge([$exe], $args), null, ['FETCH_DATA_HOME' => $toolDir]));

/**
 * Runs a command with this console's input and output and returns its exit code.
 *
 * @param list<string>          $command
 * @param array<string, string> $env     variables to add to the environment
 */
function run(array $command, ?string $cwd = null, array $env = []): int {
	$environment = array_merge(getenv(), $env);
	$process = proc_open($command, [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes, $cwd, $environment);
	if(!is_resource($process)){
		fwrite(STDERR, "Could not start " . $command[0] . "\n");
		return 1;
	}
	return proc_close($process);
}

/** Finds a program on PATH (with Windows' PATHEXT extensions), or returns null. */
function findExecutable(string $name, bool $windows): ?string {
	$extensions = $windows ? array_merge([''], explode(';', strtolower(getenv('PATHEXT') ?: '.exe;.bat;.cmd'))) : [''];
	if(str_contains($name, '/') || str_contains($name, '\\')){
		foreach($extensions as $ext){
			if(is_file($name . $ext)){
				return $name . $ext;
			}
		}
		return null;
	}
	foreach(explode(PATH_SEPARATOR, getenv('PATH') ?: '') as $dir){
		if($dir === ''){
			continue;
		}
		foreach($extensions as $ext){
			$candidate = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $name . $ext;
			if(is_file($candidate) && ($windows || is_executable($candidate))){
				return $candidate;
			}
		}
	}
	return null;
}
