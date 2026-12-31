<?php
require_once 'auth.inc';
require_once 'guiconfig.inc';
require_once __DIR__ . '/webterminal-lib.inc';

use common\session;
use webterminal_ext\WebTerminal;
use function webterminal_ext\t;

$script = dirname(__DIR__) . '/webterminal-init';
//	the folder where "webterminal-init upgrade" tells how far it is
$upgrade = '/var/run/webterminal-ext-upgrade';
//	the buttons of the maintenance tab ask with fetch, auth.inc checks the request
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['maintenance'])):
	header('Content-Type: application/json');
	header('Cache-Control: no-store');
	if(!session::is_admin()):
		http_response_code(403);
		exit;
	endif;
//	run it on its own, after the answer has been sent: it can restart this web server
	$detach = function(string $arguments) use ($script) : void {
		$command = sprintf('sleep 1; /bin/sh %s %s',escapeshellarg($script),$arguments);
		exec(sprintf('/usr/sbin/daemon -f /bin/sh -c %s < /dev/null > /dev/null 2>&1',escapeshellarg($command)));
	};
	$reply = [];
	if($_POST['maintenance'] === 'close'):
		mwexec(escapeshellarg($script) . ' close');
		$reply = ['open' => WebTerminal::running()];
	elseif($_POST['maintenance'] === 'uninstall'):
		$detach(isset($_POST['delete_folder']) ? 'remove --delete-folder' : 'remove');
	elseif($_POST['maintenance'] === 'upgrade' || $_POST['maintenance'] === 'packages'):
		if(trim((string)@file_get_contents($upgrade . '/state')) !== 'running' || time() - (int)@filemtime($upgrade . '/log') > 120):
			@unlink($upgrade . '/state');
			@unlink($upgrade . '/log');
			$detach($_POST['maintenance'] === 'upgrade' ? 'upgrade' : 'update');
		endif;
	elseif($_POST['maintenance'] === 'idle'):
		if(!WebTerminal::set_idle($_POST['idle'] ?? null)):
			http_response_code(409);
		endif;
	elseif($_POST['maintenance'] === 'count'):
		$reply = ['open' => WebTerminal::running()];
	elseif($_POST['maintenance'] === 'versions'):
		exec(escapeshellarg($script) . ' versions',$lines);
		foreach($lines as $line):
			$part = explode(' ',$line);
			if(count($part) === 4):
				$reply[$part[0]] = ['from' => $part[1],'used' => $part[2],'offered' => $part[3]];
			endif;
		endforeach;
		$check = [];
		exec(escapeshellarg($script) . ' check',$check);
		$reply['problems'] = $check;
	elseif($_POST['maintenance'] === 'status'):
//		the WebGUI keeps compiled pages for a minute: the new ones have to show at once
		if(trim((string)@file_get_contents($upgrade . '/state')) === 'done' && function_exists('opcache_reset')):
			opcache_reset();
		endif;
		clearstatcache();
		$bytes = array_sum(array_map('filesize',glob($upgrade . '/package*.tar.gz') ?: []));
		$download = dirname(__DIR__) . '/download';
		if(is_dir($download)):
			foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($download,FilesystemIterator::SKIP_DOTS)) as $file):
				$bytes += $file->isFile() && !$file->isLink() ? $file->getSize() : 0;
			endforeach;
		endif;
		$reply = [
			'state' => trim((string)@file_get_contents($upgrade . '/state')),
			'log' => (string)@file_get_contents($upgrade . '/log'),
			'bytes' => $bytes
		];
	endif;
	echo json_encode($reply,JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
endif;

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
		case 'list':
			$answer = ['terminals' => WebTerminal::mine()];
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
$problems = [];
exec(escapeshellarg($script) . ' check',$problems);
$h = fn(string $text) : string => htmlspecialchars($text,ENT_QUOTES);
$ttyd = (string)@readlink('/usr/local/bin/webterminal-ttyd');
$open = WebTerminal::running();
$durations = [
	900 => t('15 minutes'),
	1800 => t('30 minutes'),
	3600 => t('1 hour'),
	14400 => t('4 hours'),
	28800 => t('8 hours'),
	86400 => t('24 hours'),
	0 => t('Never')
];
//	texts which the script of the maintenance tab writes
$messages = [
	'Starting...',
	'No answer from the server, load the page again.',
	'Unknown',
	'%s, comes with XigmaNAS and is updated with it',
	'%s, could not ask FreeBSD for the newest one',
	'%s, up to date',
	'%s, version %s is available: use Update',
	'%s, could not ask GitHub for the newest one',
	'%s, FreeBSD offers %s: use Update packages',
	'All is well',
	'Checking...',
	'Uninstall Web Terminal?',
	'Update ttyd and tmux? The open terminals are closed.',
	'Web Terminal is being removed, the web server restarts. In a few seconds the start page opens.',
];
?>
<table role="presentation" id="area_navigator"><tbody><tr><td class="tabnavtbl">
	<ul id="tabnav">
		<li class="tabact"><a href="#terminal" data-webterminal-tab="terminal"><span><?=$h(t('Terminal'));?></span></a></li>
		<li class="tabinact"><a href="#maintenance" data-webterminal-tab="maintenance"><span><?=$h(t('Maintenance'));?></span></a></li>
	</ul>
</td></tr></tbody></table>
<table role="presentation" id="area_data"><tbody><tr><td id="area_data_frame">
<?php foreach($problems as $problem):?>
<?php print_warning_box($problem);?>
<?php endforeach;?>
<div id="webterminal_tab_terminal">
<?php if(!WebTerminal::available()):?>
	<p><?=$h(t('The terminal is only for administrators. If you are one, run webterminal-init install again.'));?></p>
<?php else:?>
	<meta name="webterminal-ext" content="<?=$h(WebTerminal::settings());?>">
	<link href="<?=$asset('css/webterminal.css');?>" rel="stylesheet" type="text/css">
	<style>
		#webterminal_ext_bar .webterminal-panel { top: calc(100% + 0.6rem); right: 0; bottom: auto; max-height: 75vh; color: #383a42; }
		#webterminal_ext_bar .webterminal-dark .webterminal-panel { color: #abb2bf; }
		#webterminal_ext_box { display: flex; flex-direction: column; height: var(--webterminal-ext-height, calc(100vh - 19rem)); min-height: 20rem; }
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
//		the terminal takes the height which is left between what is above it and the footer of the page
		var fit = function() {
			var box = document.getElementById('webterminal_ext_box');
			if(!box || box.offsetParent === null || box.classList.contains('webterminal-ext-large') || document.fullscreenElement) {
				return;
			}
			var below = parseFloat($(box).closest('#area_data_frame').css('padding-bottom')) || 0;
			below += $('#g4f').outerHeight(true) || 0;
			var height = Math.floor(window.innerHeight - (box.getBoundingClientRect().top + window.scrollY) - below - 2);
			box.style.setProperty('--webterminal-ext-height',height + 'px');
		};
		$(window).on('resize load',fit);
		$(document).on('fullscreenchange',fit);
		$('[data-webterminal-tab="terminal"]').on('click',function() { setTimeout(fit); });
		setTimeout(fit);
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
				<tr><td class="celltag"><?=$h(t('Version'));?></td><td class="celldata"><span data-webterminal-version="extension"><?=$h($version);?></span></td></tr>
				<tr><td class="celltag"><?=$h(t('Folder'));?></td><td class="celldata"><?=$h(dirname(__DIR__));?></td></tr>
				<tr><td class="celltag"><?=$h(t('Status'));?></td><td class="celldata" id="webterminal_status"><?=$h($problems === [] ? t('All is well') : implode(' ',$problems));?></td></tr>
				<?php html_separator();?>
			</tbody>
		</table>
		<table role="presentation" class="area_data_settings">
			<colgroup><col class="area_data_settings_col_tag"><col class="area_data_settings_col_data"></colgroup>
			<thead><?php html_titleline2(t('Programs'),2);?></thead>
			<tbody>
				<tr><td class="celltag">ttyd</td><td class="celldata"><span data-webterminal-version="ttyd"><?=$h(t('Checking...'));?></span><br><?=$h($ttyd === '' ? '-' : $ttyd);?></td></tr>
				<tr><td class="celltag">tmux</td><td class="celldata"><span data-webterminal-version="tmux"><?=$h(t('Checking...'));?></span></td></tr>
				<tr><td class="celltag"></td><td class="celldata">
					<button type="submit" class="formbtn" data-webterminal-action="refresh"><?=$h(t('Refresh'));?></button>
				</td></tr>
				<?php html_separator();?>
			</tbody>
		</table>
		<table role="presentation" class="area_data_settings">
			<colgroup><col class="area_data_settings_col_tag"><col class="area_data_settings_col_data"></colgroup>
			<thead><?php html_titleline2(t('Terminals'),2);?></thead>
			<tbody>
				<tr><td class="celltag"><?=$h(t('Open terminals'));?></td><td class="celldata" id="webterminal_open"><?=$open;?></td></tr>
				<tr><td class="celltag"><?=$h(t('Idle timeout'));?></td><td class="celldata">
					<select name="idle" id="webterminal_idle" class="formfld">
<?php foreach(WebTerminal::IDLE as $seconds):?>
						<option value="<?=$seconds;?>"<?=$seconds === WebTerminal::idle() ? ' selected="selected"' : '';?>><?=$h($durations[$seconds]);?></option>
<?php endforeach;?>
					</select> <span id="webterminal_idle_saved" hidden="hidden"><?=$h(t('Saved'));?></span><br>
					<?=$h(t('A terminal which waits for a command is closed after this time without use, a running command is never stopped.'));?>
					<?=$h(t('Terminals keep running when you close the page or log out: log in again to return to them.'));?>
					<?=$h(t('To end them, use Close all terminals. A restart of the server ends them too.'));?>
				</td></tr>
				<?php html_separator();?>
			</tbody>
		</table>
		<table role="presentation" class="area_data_settings">
			<colgroup><col class="area_data_settings_col_tag"><col class="area_data_settings_col_data"></colgroup>
			<thead><?php html_titleline2(t('Update'),2);?></thead>
			<tbody>
				<tr><td class="celltag"><?=$h(t('Update'));?></td><td class="celldata">
					<?=$h(t('Gets the last release published on GitHub. An interrupted download goes on where it stopped. The open terminals stay open.'));?>
					<pre id="webterminal_progress" hidden="hidden"></pre>
				</td></tr>
				<tr><td class="celltag"><?=$h(t('Update packages'));?></td><td class="celldata">
					<?=$h(t('Gets the newest ttyd, tmux and their libraries from FreeBSD: the programs which run the terminal, not the extension.'));?>
					<?=$h(t('It closes the open terminals and whatever runs in them. The WebGUI does not restart. If the new programs do not start, the previous ones come back.'));?>
					<?=$h(t('The button is only active when FreeBSD has a newer version.'));?>
				</td></tr>
				<?php html_separator();?>
			</tbody>
		</table>
		<table role="presentation" class="area_data_settings">
			<colgroup><col class="area_data_settings_col_tag"><col class="area_data_settings_col_data"></colgroup>
			<thead><?php html_titleline2(t('Uninstall'),2);?></thead>
			<tbody>
				<tr><td class="celltag"><?=$h(t('Uninstall'));?></td><td class="celldata">
					<?=$h(t('Closes the terminals, removes the menu, the floating window, the start task and the line of the web server, and restarts the web server.'));?><br>
					<label><input type="checkbox" name="delete_folder" value="yes"> <?=$h(t('Also delete the folder of the extension'));?></label>
				</td></tr>
			</tbody>
		</table>
		<div id="submit">
			<button type="submit" class="formbtn" data-webterminal-action="upgrade"><?=$h(t('Update'));?></button>
			<button type="submit" class="formbtn" data-webterminal-action="packages" disabled="disabled"><?=$h(t('Update packages'));?></button>
			<button type="submit" class="formbtn" data-webterminal-action="close"><?=$h(t('Close all terminals'));?></button>
			<button type="submit" class="formbtn" data-webterminal-action="uninstall"><?=$h(t('Uninstall'));?></button>
		</div>
		<div id="remarks">
			<div id="remark_note"><strong class="red">Note:</strong></div>
			<div>For general information visit the following link(s):</div>
			<div id="enumeration"><ul><li><a href="https://github.com/rucko24/xigmanas-web-terminal-extension" target="_blank" rel="noopener noreferrer">Web Terminal extension on GitHub: source code, releases and problems.</a></li></ul></div>
		</div>
<?php include_once 'formend.inc';?>
	</form>
</div>
<script>
//	the tabs change without loading the page again, the terminal stays connected
$(function() {
	var texts = <?=json_encode(array_map('webterminal_ext\t',array_combine($messages,$messages)),JSON_HEX_TAG | JSON_UNESCAPED_UNICODE);?>;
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

//	the buttons of the maintenance tab work without loading the page again
	var go = function(target) {
		if(window.webterminalExt) {
			window.webterminalExt.leaving();
		}
		if(target) {
			window.location.href = target;
		} else {
			window.location.reload();
		}
	};
	var progress = $('#webterminal_progress');
	var say = function(text) {
		progress.text(text).prop('hidden',false);
	};
	var ask = function(action) {
		var data = new FormData(document.getElementById('iform'));
		data.set('maintenance',action);
		return fetch('webterminal_gui.php',{ method: 'POST',body: data,credentials: 'same-origin' }).then(function(response) {
			if(!response.ok) {
				throw new Error(response.status);
			}
			return response.json();
		});
	};
	var newer = false;
	var busy = function(on) {
		$('[data-webterminal-action]').prop('disabled',on);
		if(!newer) {
			$('[data-webterminal-action="packages"]').prop('disabled',true);
		}
	};
	var failed = function() {
		busy(false);
		say(texts['No answer from the server, load the page again.']);
	};
//	the web server may restart during an update: try again for a while
	var follow = function(misses) {
		setTimeout(function() {
			ask('status').then(function(status) {
				var size = status.bytes > 0 ? ' (' + Math.ceil(status.bytes / 1024) + ' KB)' : '';
				say((status.log || texts['Starting...']).replace('Downloading...','Downloading...' + size));
				if(status.state === 'done') {
					setTimeout(function() { go(); },4000);
				} else if(status.state === 'current' || status.state === 'error') {
					busy(false);
				} else if(misses < 120) {
					follow(misses + 1);
				} else {
					failed();
				}
			}).catch(function() {
				if(misses < 120) {
					follow(misses + 1);
				} else {
					failed();
				}
			});
		},1000);
	};
//	versions of ttyd and tmux, asked when the tab is opened: pkg can take a moment
	var describe = function(version) {
		if(!version || version.used === '-') {
			return texts['Unknown'];
		}
		var text = version.used;
		if(version.from === 'github') {
			if(version.offered === '-') {
				return texts['%s, could not ask GitHub for the newest one'].replace('%s',text);
			}
			return version.offered === text ? texts['%s, up to date'].replace('%s',text) : texts['%s, version %s is available: use Update'].replace('%s',text).replace('%s',version.offered);
		}
		if(version.from === 'system') {
			return texts['%s, comes with XigmaNAS and is updated with it'].replace('%s',text);
		}
		if(version.offered === '-') {
			return texts['%s, could not ask FreeBSD for the newest one'].replace('%s',text);
		}
		return version.offered === version.used ? texts['%s, up to date'].replace('%s',text) : texts['%s, FreeBSD offers %s: use Update packages'].replace('%s',text).replace('%s',version.offered);
	};
	var asked = false;
	var versions = function() {
		if(asked || $('#webterminal_tab_maintenance').prop('hidden')) {
			return;
		}
		asked = true;
		var write = function(reply) {
			newer = $.grep(Object.keys(reply),function(name) {
				var version = reply[name];
				return version.from === 'download' && version.offered !== '-' && version.offered !== version.used;
			}).length > 0;
			$('[data-webterminal-action="packages"]').prop('disabled',!newer);
			if(reply.problems) {
				$('#webterminal_status').text(reply.problems.length === 0 ? texts['All is well'] : reply.problems.join(' '));
			}
			$('[data-webterminal-version]').each(function() {
				var version = reply[$(this).attr('data-webterminal-version')];
//				red: there is a newer one
				var old = !!version && version.used !== '-' && version.offered !== '-' && version.offered !== version.used && version.from !== 'system';
				$(this).text(describe(version)).css({ color: old ? '#c00000' : '', fontWeight: old ? 'bold' : '' });
			});
		};
		return ask('versions').then(write).catch(function() { write({}); });
	};
	$('[data-webterminal-tab]').on('click',versions);
	versions();

//	they are submit buttons to look like the others of XigmaNAS, but the form is not sent
//	the number of open terminals follows what happens, only while somebody looks at it
	var count = function() {
		if($('#webterminal_tab_maintenance').prop('hidden') || document.hidden) {
			return;
		}
		ask('count').then(function(reply) {
			$('#webterminal_open').text(reply.open);
		}).catch(function() {
//			the web server may be restarting, the next time will tell
		});
	};
	setInterval(count,3000);
	$('[data-webterminal-tab]').on('click',count);
	$(document).on('visibilitychange',count);

	$('#webterminal_idle').on('change',function() {
		var saved = $('#webterminal_idle_saved').prop('hidden',true);
		ask('idle').then(function() {
			saved.prop('hidden',false);
		}).catch(failed);
	});

	$('[data-webterminal-action]').on('click',function(event) {
		event.preventDefault();
		var action = $(this).attr('data-webterminal-action');
//		only what can change is asked again, not the whole page
		if(action === 'refresh') {
			var button = $(this).prop('disabled',true);
			$('[data-webterminal-version]').text(texts['Checking...']).css({ color: '', fontWeight: '' });
			$('#webterminal_status').text(texts['Checking...']);
			asked = false;
			count();
			versions().then(function() { button.prop('disabled',false); });
			return;
		}
		if(action === 'uninstall' && !window.confirm(texts['Uninstall Web Terminal?'])) {
			return;
		}
		if(action === 'packages' && !window.confirm(texts['Update ttyd and tmux? The open terminals are closed.'])) {
			return;
		}
		busy(true);
		ask(action).then(function(reply) {
			if(action === 'upgrade' || action === 'packages') {
				say(texts['Starting...']);
				follow(0);
			} else if(action === 'close') {
				$('#webterminal_open').text(reply.open);
				busy(false);
			} else {
				say(texts['Web Terminal is being removed, the web server restarts. In a few seconds the start page opens.']);
				setTimeout(function() { go('index.php'); },20000);
			}
		}).catch(failed);
	});
});
</script>
</td></tr></tbody></table>
<?php
include_once 'fend.inc';
