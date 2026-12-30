<?php
// adds or removes the start task of the extension and the line which tells the web server of the
// WebGUI about the terminals (System > General Setup, auxiliary parameters)
require_once 'autoload.php';
require_once 'config.inc';
require_once 'util.inc';

use common\arr;

// php-cgi does not fill argv
$add = getenv('WT_ACTION') === 'add';
$dir = getenv('WT_DIR');

$params = &arr::make_branch($config,'rc','param');
$others = array_values(array_filter($params,fn($param) => !str_contains($param['value'] ?? '','/webterminal-init boot')));
if($add):
	$others[] = [
		'uuid' => uuid(),
		'name' => 'Web Terminal Extension',
		'value' => $dir . '/webterminal-init boot',
		'comment' => 'Start Web Terminal',
		'typeid' => '2',
		'enable' => true
	];
endif;
$params = $others;
unset($params);

$lines = &arr::make_branch($config,'system','webgui','auxparam');
$others = array_values(array_filter($lines,fn($line) => !str_contains($line,'/lighttpd.conf 2>/dev/null; true')));
if($add):
//	a missing file must not stop the web server
	$others[] = sprintf('include_shell "cat %s/lighttpd.conf 2>/dev/null; true"',$dir);
endif;
$lines = $others;
unset($lines);
write_config();
