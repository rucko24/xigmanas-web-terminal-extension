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
	expect($read('README.md'))->toContain('Version ' . trim($read('version')) . '.');
});

test('the module of the proxy is loaded only when XigmaNAS does not load it',function() use ($root) {
	$dir = sys_get_temp_dir() . '/wt-' . uniqid();
	mkdir($dir . '/var/etc',0700,true);
	$conf = fn() : string => (string)shell_exec('WT_ROOT=' . escapeshellarg($dir) . ' sh ' . escapeshellarg($root . '/webterminal-init') . ' conf');
	file_put_contents($dir . '/var/etc/lighttpd.conf',"server.modules = (\n  \"mod_setenv\"\n )\n");
	expect($conf())->toContain('server.modules += ( "mod_proxy" )');
	file_put_contents($dir . '/var/etc/lighttpd.conf',"server.modules = (\n  \"mod_proxy\",\n )\n");
	expect($conf())->not->toContain('mod_proxy');
	unlink($dir . '/var/etc/lighttpd.conf');
	rmdir($dir . '/var/etc'); rmdir($dir . '/var'); rmdir($dir);
});

test('the newest entry of the changelog is the one of the version',function() use ($read) {
	preg_match('/^(\d+\.\d+\.\d+)\.{3}/m',$read('CHANGELOG'),$newest);
	expect($newest[1])->toBe(trim($read('version')));
});

test('the folder is deleted only when it has nothing else',function() use ($root) {
	$script = file_get_contents($root . '/webterminal-init');
	preg_match('/^delete_folder\(\) \{.*?^\}/ms',$script,$function);
	foreach([true,false] as $other):
		$dir = sys_get_temp_dir() . '/wt-' . uniqid();
		mkdir($dir . '/gui',0700,true);
		touch($dir . '/webterminal-init');
		touch($dir . '/.gitignore');
		if($other):
			touch($dir . '/my-photos.jpg');
		endif;
		shell_exec('DIR=' . escapeshellarg($dir) . ' sh -c ' . escapeshellarg('logger() { :; }; ' . $function[0] . "\ndelete_folder") . ' 2>&1');
		expect(is_dir($dir))->toBe($other);
		if($other):
			array_map('unlink',[$dir . '/my-photos.jpg',$dir . '/webterminal-init',$dir . '/.gitignore']);
			rmdir($dir . '/gui');
			rmdir($dir);
		endif;
	endforeach;
});

test('the menu, the script and the installer use the page which exists',function() use ($root,$read) {
	expect(is_file($root . '/gui/webterminal_gui.php'))->toBeTrue()
		->and($read('gui/ext/webterminal/menu.inc'))->toContain('"webterminal_gui.php"')
		->and($read('gui/ext/webterminal/js/webterminal.js'))->toContain('"/webterminal_gui.php"')
		->and($read('webterminal-init'))->toContain('"${WWW}/webterminal_gui.php"');
});

test('the settings panel of the page opens under its bar and can be read',function() use ($read) {
//	without them the panel opens below the window, with white letters
	expect($read('gui/webterminal_gui.php'))->toContain('#webterminal_ext_bar { position: relative;')
		->and($read('gui/webterminal_gui.php'))->toContain('max-height: 75vh; color: #383a42; }');
});

test('an update installs a newer version and never an older one',function() use ($root) {
	$script = file_get_contents($root . '/webterminal-init');
	$functions = '';
	foreach(['download','newer','step','failed','upgrade'] as $name):
		preg_match('/^' . $name . '\(\) \{(?:[^\n]*\}$|.*?^\})/ms',$script,$function);
		$functions .= ($function[0] ?? '') . "\n";
	endforeach;
	foreach(['1.0.1' => '1.0.1','0.9.0' => '1.0.0'] as $offered => $expected):
		$base = sys_get_temp_dir() . '/wt-' . uniqid();
		mkdir($base . '/dir/gui',0700,true);
		mkdir($base . '/package/top/gui',0700,true);
		file_put_contents($base . '/dir/version',"1.0.0\n");
		file_put_contents($base . '/package/top/version',"$offered\n");
		foreach(['webterminal-init','webterminal-run'] as $name):
			file_put_contents($base . '/package/top/' . $name,"exit 0\n");
		endforeach;
		foreach(['CHANGELOG','LICENSE','README.md','postinit.php','gui/webterminal_gui.php','gui/a.inc'] as $name):
			file_put_contents($base . '/package/top/' . $name,"x\n");
		endforeach;
		copy($base . '/package/top/webterminal-init',$base . '/dir/webterminal-init');
		shell_exec('cd ' . escapeshellarg($base . '/package') . ' && tar -czf ../new.tar.gz top');
		$stubs = 'latest_release() { echo "$OFFERED $URL 0"; }; curl() { return 7; }; fetch() { cp "$7" "$6"; }; php() { :; }; logger() { :; }; service() { :; }; ';
		shell_exec(sprintf('DIR=%s UPGRADE=%s URL=%s OFFERED=%s sh -c %s 2>&1',escapeshellarg($base . '/dir'),escapeshellarg($base . '/run'),escapeshellarg($base . '/new.tar.gz'),$offered,escapeshellarg($stubs . $functions . "upgrade")));
		expect(trim(file_get_contents($base . '/dir/version')))->toBe($expected)
			->and(trim(file_get_contents($base . '/run/state')))->toBe($offered === '1.0.1' ? 'done' : 'current');
		shell_exec('rm -rf ' . escapeshellarg($base));
	endforeach;
});

test('the buttons of the maintenance tab have the look of XigmaNAS',function() use ($read) {
//	gui.css only styles submit and reset buttons
	$page = $read('gui/webterminal_gui.php');
	expect($page)->not->toContain('<button type="button" class="formbtn"')
		->and(substr_count($page,'<button type="submit" class="formbtn" data-webterminal-action='))->toBe(5)
		->and($page)->toContain('event.preventDefault();');
});

test('the page of the extension opens a new terminal when the last one is closed',function() use ($read) {
	$script = $read('gui/ext/webterminal/js/webterminal.js');
	expect($script)->toContain('again(closed);')
		->and($script)->toContain('again(close());');
});

test('the number of open terminals is asked again while it is shown',function() use ($read) {
	expect($read('gui/webterminal_gui.php'))->toContain('setInterval(count,3000);')
		->and($read('gui/webterminal-lib.inc'))->toContain('public static function running(): int');
});

test('the terminal fits the window and the versions have their own refresh',function() use ($read) {
	$page = $read('gui/webterminal_gui.php');
	expect($page)->toContain('var(--webterminal-ext-height')
		->and($page)->toContain('data-webterminal-action="refresh"');
});

test('everything which GitHub puts in the folder can be deleted with it',function() use ($root) {
	preg_match('/^\s+(\.gitignore\|[^)]*)\) ;;/m',file_get_contents($root . '/webterminal-init'),$allowed);
	$files = explode("\n",trim((string)shell_exec('git -C ' . escapeshellarg($root) . ' ls-files')));
	$entries = array_unique(array_map(fn(string $file) : string => explode('/',$file)[0],$files));
	expect(array_values(array_diff($entries,explode('|',$allowed[1]))))->toBe([]);
});

test('every text of the pages is translated and the compiled catalogues are up to date',function() use ($root,$read) {
	preg_match_all("/(?<![\\w>])t\\('((?:[^'\\\\]|\\\\.)*)'\\)/",$read('gui/webterminal-lib.inc') . $read('gui/webterminal_gui.php'),$used);
	preg_match('/\\$messages = \\[(.*?)\\];/s',$read('gui/webterminal_gui.php'),$list);
	preg_match_all("/'([^']+)',/",$list[1],$script);
	$texts = array_unique(array_merge($used[1],$script[1]));
	expect(count($texts))->toBeGreaterThan(60);
	foreach(['es','fr'] as $language):
		$mo = file_get_contents("$root/locale-webterminal/$language/LC_MESSAGES/webterminal.mo");
		$count = unpack('V',$mo,8)[1];
		$catalogue = [];
		for($i = 0;$i < $count;$i++):
			[,$length,$offset] = unpack('V2',$mo,28 + 8 * $i);
			[,$size,$position] = unpack('V2',$mo,28 + 8 * $count + 8 * $i);
			$catalogue[substr($mo,$offset,$length)] = substr($mo,$position,$size);
		endfor;
		$po = $read("locale-webterminal/$language/LC_MESSAGES/webterminal.po");
		foreach($texts as $text):
			expect($catalogue)->toHaveKey($text);
			expect($po)->toContain('msgstr ' . json_encode($catalogue[$text],JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
		endforeach;
	endforeach;
});

test('Enter on the notice of ttyd connects again with a new token',function() use ($read) {
	$script = $read('gui/ext/webterminal/js/webterminal.js');
	expect($script)->toContain('if (event.key === "Enter" && disconnected(inner)) {')
		->and($script)->toContain('ask({ action: "resume", id: tab.id }).then(function(terminal) {');
});
