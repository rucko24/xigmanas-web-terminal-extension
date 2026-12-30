<?php
require_once 'auth.inc';
require_once 'guiconfig.inc';
require_once __DIR__ . '/webterminal-lib.inc';

use common\session;
use webterminal_ext\WebTerminal;

//	POST requests open and close the terminals for webterminal.js, auth.inc checks them
if($_SERVER['REQUEST_METHOD'] === 'POST'):
	header('Content-Type: application/json');
	header('Cache-Control: no-store');
	if(!WebTerminal::available()):
		http_response_code(404);
		exit;
	endif;
	session::commit();
	$jail = $_POST['jail'] ?? '';
	switch($_POST['action'] ?? ''):
		case 'open':
			$answer = WebTerminal::open(is_string($jail) ? $jail : '');
			break;
		case 'resume':
			$answer = WebTerminal::resume($_POST['id'] ?? null);
			break;
		case 'close':
			WebTerminal::close($_POST['id'] ?? null);
			$answer = [];
			break;
		case 'write':
			$text = $_POST['text'] ?? null;
			$answer = is_string($text) && WebTerminal::write($_POST['id'] ?? null,$text) ? [] : ['error' => 'write'];
			break;
		default:
			$answer = ['error' => 'action'];
			break;
	endswitch;
	if(isset($answer['error'])):
		http_response_code(409);
	endif;
	echo json_encode($answer,JSON_FORCE_OBJECT);
	exit;
endif;

//	other extensions open a jail with ?jail=name
$jail = $_GET['jail'] ?? '';
$jail = is_string($jail) && in_array($jail,WebTerminal::jails(),true) ? $jail : '';
$version = trim((string)@file_get_contents(dirname(__DIR__) . '/version'));
$asset = fn(string $file) : string => '/ext/webterminal/' . $file . '?v=' . rawurlencode($version);
$pgtitle = [gettext('Extensions'),'Web Terminal'];
include 'fbegin.inc';
?>
<table id="area_data"><tbody><tr><td id="area_data_frame">
<?php
exec(escapeshellarg(dirname(__DIR__) . '/webterminal-init') . ' check',$problems);
foreach($problems as $problem):
	print_warning_box($problem);
endforeach;
?>
<?php if(!WebTerminal::available()):?>
	<p>The terminal is only for administrators. If you are one, run <code>webterminal-init install</code> again.</p>
<?php else:?>
	<meta name="webterminal-ext" content="<?=htmlspecialchars(WebTerminal::settings(),ENT_QUOTES);?>">
	<link href="<?=$asset('css/webterminal.css');?>" rel="stylesheet" type="text/css">
	<style>
		#webterminal_ext_bar .webterminal-panel { top: calc(100% + 0.6rem); right: 0; bottom: auto; max-height: 75vh; }
		#webterminal_ext_host { display: flex; flex-direction: column; height: calc(100vh - 16rem); min-height: 20rem; }
	</style>
	<div id="webterminal_ext_bar"></div>
	<div id="webterminal_ext_host" data-webterminal-ext="webterminal_ext_bar"></div>
	<script src="<?=$asset('js/webterminal.js');?>"></script>
	<script>
	$(function() {
		window.webterminalExt.open(<?=$jail === '' ? '' : json_encode(['jail' => $jail],JSON_HEX_TAG);?>);
	});
	</script>
<?php endif;?>
	<p>Web Terminal <?=htmlspecialchars($version);?></p>
</td></tr></tbody></table>
<?php
include 'fend.inc';
