<?php
$script = dirname(__DIR__,2) . '/webterminal-init';

it('downloads with fetch when curl fails and keeps what was wrong',function() use ($script) {
	preg_match('/^download\(\) \{.*?^\}/ms',file_get_contents($script),$function);
	$work = sys_get_temp_dir() . '/download-' . bin2hex(random_bytes(6));
	mkdir($work,0700);
	$run = function(string $fetch) use ($work,$function) : array {
		file_put_contents("$work/curl","#!/bin/sh\necho 'curl: no route' >&2\nexit 7\n");
		file_put_contents("$work/fetch","#!/bin/sh\n$fetch\n");
		file_put_contents("$work/sleep","#!/bin/sh\n");
		foreach(['curl','fetch','sleep'] as $name) chmod("$work/$name",0700);
		@unlink("$work/out");
		exec('PATH=' . escapeshellarg($work) . ':$PATH /bin/sh -c ' . escapeshellarg($function[0] . "\ndownload http://example.invalid 0 '$work/out'"),$output,$code);
		return [$code,trim((string)@file_get_contents("$work/out")),trim((string)@file_get_contents("$work/out.error"))];
	};
//	fetch -q -r -T 30 -o FILE URL
	expect($run('echo package > "$6"'))->toBe([0,'package','']);
	[$code,,$error] = $run("echo 'fetch: refused' >&2; exit 1");
	expect($code)->toBe(1)->and($error)->toBe('fetch: refused');
	exec('rm -rf ' . escapeshellarg($work));
});
