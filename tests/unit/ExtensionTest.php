<?php
$root = dirname(__DIR__,2);
$read = fn(string $file) : string => file_get_contents($root . '/' . $file);

test('the web server knows a socket for each terminal',function() use ($root) {
	$conf = shell_exec('sh ' . escapeshellarg($root . '/webterminal-init') . ' conf');
	expect(substr_count($conf,'proxy.server'))->toBe(16)
		->and($conf)->toContain('$HTTP["url"] =~ "^/webterminal-ext/16/" {')
		->and($conf)->toContain('"/var/run/webterminal-ext/16/ttyd.sock"');
});

test('the number of terminals is the same everywhere',function() use ($read) {
	expect($read('webterminal-init'))->toContain('SLOTS=16')
		->and($read('gui/webterminal-lib.inc'))->toContain('SLOTS = 16;')
		->and($read('webterminal-run'))->toContain('[1-9]|1[0-6])');
});

test('nothing is shared with the terminal of the core',function() use ($read) {
	foreach(['webterminal-run','gui/webterminal-lib.inc','gui/ext/webterminal/js/webterminal.js'] as $file):
		expect($read($file))->not->toContain('/var/run/webterminal/')
			->not->toContain('"/webterminal.php"')
			->not->toContain('/etc/webterminal')
			->not->toContain('window.webterminal.');
	endforeach;
});

test('the version is the one of the README',function() use ($read) {
	expect($read('README.md'))->toContain('Version ' . trim($read('VERSION')) . '.');
});
