<?php
require_once 'auth.inc';
require_once 'guiconfig.inc';
require_once __DIR__ . '/webterminal-lib.inc';

use common\session;
use webterminal_ext\WebTerminal;

$script = dirname(__DIR__) . '/webterminal-init';
$removed = false;
//	the buttons of the maintenance tab, auth.inc checks the request
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['maintenance'])):
	if(!session::is_admin()):
		http_response_code(403);
		exit;
	endif;
	if($_POST['maintenance'] === 'close'):
		mwexec(escapeshellarg($script) . ' close');
		header('Location: webterminal_gui.php#maintenance');
		exit;
	elseif($_POST['maintenance'] === 'uninstall'):
		$delete = isset($_POST['delete_folder']) ? ' --delete-folder' : '';
//		it restarts this web server: run it on its own, after this page has been sent
		$command = sprintf('sleep 3; /bin/sh %s remove%s',escapeshellarg($script),$delete);
		exec(sprintf('/usr/sbin/daemon -f /bin/sh -c %s < /dev/null > /dev/null 2>&1',escapeshellarg($command)));
		$removed = true;
	endif;
endif;

//	POST requests open and close the terminals for webterminal.js, auth.inc checks them
if($_SERVER['REQUEST_METHOD'] === 'POST' && !$removed):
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
//	the address changes with the file, the browser does not keep an old script
$asset = fn(string $file) : string => '/ext/webterminal/' . $file . '?v=' . (int)@filemtime(__DIR__ . '/ext/webterminal/' . $file);
$pgtitle = [gettext('Extensions'),'Web Terminal'];
include_once 'fbegin.inc';
if($removed):
?>
<table role="presentation" id="area_data"><tbody><tr><td id="area_data_frame">
	<p>Web Terminal is being removed, the web server restarts. In a few seconds the start page opens.</p>
</td></tr></tbody></table>
<script>setTimeout(function() { window.location.href = 'index.php'; },20000);</script>
<?php
	include_once 'fend.inc';
	exit;
endif;
$problems = [];
exec(escapeshellarg($script) . ' check',$problems);
$h = fn(string $text) : string => htmlspecialchars($text,ENT_QUOTES);
$ttyd = (string)@readlink('/usr/local/bin/webterminal-ttyd');
$open = count(glob(WebTerminal::DIRECTORY . '/[0-9]*') ?: []);
?>
<table role="presentation" id="area_navigator"><tbody><tr><td class="tabnavtbl">
	<ul id="tabnav">
		<li class="tabact"><a href="#terminal" data-webterminal-tab="terminal"><span>Terminal</span></a></li>
		<li class="tabinact"><a href="#maintenance" data-webterminal-tab="maintenance"><span>Maintenance</span></a></li>
	</ul>
</td></tr></tbody></table>
<table role="presentation" id="area_data"><tbody><tr><td id="area_data_frame">
<?php foreach($problems as $problem):?>
<?php print_warning_box($problem);?>
<?php endforeach;?>
<div id="webterminal_tab_terminal">
<?php if(!WebTerminal::available()):?>
	<p>The terminal is only for administrators. If you are one, run <code>webterminal-init install</code> again.</p>
<?php else:?>
	<meta name="webterminal-ext" content="<?=$h(WebTerminal::settings());?>">
	<link href="<?=$asset('css/webterminal.css');?>" rel="stylesheet" type="text/css">
	<style>
		#webterminal_ext_bar .webterminal-panel { top: calc(100% + 0.6rem); right: 0; bottom: auto; max-height: 75vh; color: #383a42; }
		#webterminal_ext_bar .webterminal-dark .webterminal-panel { color: #abb2bf; }
		#webterminal_ext_box { display: flex; flex-direction: column; height: calc(100vh - 19rem); min-height: 20rem; }
		#webterminal_ext_bar { position: relative; z-index: 3; flex: none; }
		#webterminal_ext_host { display: flex; flex: 1; flex-direction: column; min-height: 0; }
		#webterminal_ext_box.webterminal-ext-large { position: fixed; inset: 0; z-index: 1000; height: auto; background: #fafafa; }
		#webterminal_ext_box:fullscreen { height: 100%; background: #fafafa; }
	</style>
	<div id="webterminal_ext_box">
		<div id="webterminal_ext_bar"></div>
		<div id="webterminal_ext_host" data-webterminal-ext="webterminal_ext_bar"></div>
	</div>
	<script src="<?=$asset('js/webterminal.js');?>"></script>
	<script>
	$(function() {
//		the button Maximize asks the page to make room for the terminal
		$('#webterminal_ext_host').on('webterminal:enlarge',function(event,large) {
			$('#webterminal_ext_box').toggleClass('webterminal-ext-large',large);
		});
		window.webterminalExt.open(<?=$jail === '' ? '' : json_encode(['jail' => $jail],JSON_HEX_TAG);?>);
	});
	</script>
<?php endif;?>
</div>
<div id="webterminal_tab_maintenance" hidden="hidden">
	<form action="webterminal_gui.php" method="post" name="iform" id="iform">
		<table role="presentation" class="area_data_settings">
			<colgroup><col class="area_data_settings_col_tag"><col class="area_data_settings_col_data"></colgroup>
			<thead><?php html_titleline2('Web Terminal',2);?></thead>
			<tbody>
				<tr><td class="celltag">Version</td><td class="celldata"><?=$h($version);?></td></tr>
				<tr><td class="celltag">Folder</td><td class="celldata"><?=$h(dirname(__DIR__));?></td></tr>
				<tr><td class="celltag">Status</td><td class="celldata"><?=$problems === [] ? 'All is well' : $h(implode(' ',$problems));?></td></tr>
				<tr><td class="celltag">ttyd</td><td class="celldata"><?=$h($ttyd === '' ? '-' : $ttyd);?></td></tr>
				<tr><td class="celltag">Open terminals</td><td class="celldata"><?=$open;?></td></tr>
				<tr><td class="celltag">Update</td><td class="celldata">Run the install command of the <a href="https://github.com/rucko24/xigmanas-webterminal#install" target="_blank" rel="noopener noreferrer">README</a> again.</td></tr>
			</tbody>
		</table>
		<table role="presentation" class="area_data_settings">
			<colgroup><col class="area_data_settings_col_tag"><col class="area_data_settings_col_data"></colgroup>
			<thead><?php html_titleline2('Uninstall',2);?></thead>
			<tbody>
				<tr><td class="celltag">Uninstall</td><td class="celldata">
					Closes the terminals, removes the menu, the floating window, the start task and the line of the web server, and restarts the web server.<br>
					<label><input type="checkbox" name="delete_folder" value="yes"> Also delete the folder of the extension</label>
				</td></tr>
			</tbody>
		</table>
		<div id="submit">
			<button type="submit" class="formbtn" name="maintenance" value="close">Close all terminals</button>
			<button type="submit" class="formbtn" name="maintenance" value="uninstall" onclick="return confirm('Uninstall Web Terminal?');">Uninstall</button>
		</div>
<?php include_once 'formend.inc';?>
	</form>
</div>
<script>
//	the tabs change without loading the page again, the terminal stays connected
$(function() {
	var show = function(name) {
		$('[data-webterminal-tab]').each(function() {
			var mine = $(this).attr('data-webterminal-tab') === name;
			$(this).parent().toggleClass('tabact',mine).toggleClass('tabinact',!mine);
			$('#webterminal_tab_' + $(this).attr('data-webterminal-tab')).prop('hidden',!mine);
		});
	};
	$('[data-webterminal-tab]').on('click',function(event) {
		event.preventDefault();
//		XigmaNAS shows its spinner on a click in a tab bar, it waits for a new page
		event.stopPropagation();
		history.replaceState(null,'','#' + $(this).attr('data-webterminal-tab'));
		show($(this).attr('data-webterminal-tab'));
	});
	show(window.location.hash === '#maintenance' ? 'maintenance' : 'terminal');
});
</script>
</td></tr></tbody></table>
<?php
include_once 'fend.inc';
