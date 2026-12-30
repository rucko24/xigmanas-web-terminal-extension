<?php
require_once dirname(__DIR__,2) . '/gui/inject.php';

use function webterminal_ext\page_with_terminal;

test('the terminal is added at the end of a page with jQuery',function() {
	$jquery = false;
	expect(page_with_terminal('<script src="jquery.js"></script><body></body>','[T]',$jquery))
		->toBe('<script src="jquery.js"></script><body>[T]</body>');
});

test('jQuery may be in an earlier part of the page',function() {
	$jquery = true;
	expect(page_with_terminal('x</body>','[T]',$jquery))->toBe('x[T]</body>');
});

test('pages without jQuery, downloads and pages with the terminal are not changed',function() {
	foreach(['<body></body>','jquery, no end','jquery <meta name="webterminal-ext" content=""></body>'] as $page):
		$jquery = false;
		expect(page_with_terminal($page,'[T]',$jquery))->toBe($page);
	endforeach;
});

test('the guard does nothing without the folder of the extension',function() {
	$guard = tempnam(sys_get_temp_dir(),'guard');
	$script = escapeshellarg(dirname(__DIR__,2) . '/webterminal-init');
	file_put_contents($guard,str_replace('/gui/inject.php','/gui/not-there.php',shell_exec('sh ' . $script . ' guard')));
	exec(PHP_BINARY . ' ' . escapeshellarg($guard) . ' 2>&1',$output,$code);
	unlink($guard);
	expect($code)->toBe(0)->and($output)->toBe([]);
});

test('the guard warns an administrator when the folder is missing',function() {
	$script = escapeshellarg(dirname(__DIR__,2) . '/webterminal-init');
	$guard = str_replace(["/gui/inject.php","PHP_SAPI !== 'cli'"],['/gui/not-there.php','true'],shell_exec('sh ' . $script . ' guard'));
	$page = tempnam(sys_get_temp_dir(),'page');
	file_put_contents($page,$guard . "\$_SESSION['admin'] = true;\necho '<body></body>';\n");
	$output = shell_exec(PHP_BINARY . ' ' . escapeshellarg($page) . ' 2>&1');
	unlink($page);
	expect($output)->toContain('Web Terminal is not available')->toEndWith('</p></body>');
});
