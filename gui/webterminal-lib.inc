<?php
/*
	webterminal.php

	Part of XigmaNAS® (https://www.xigmanas.com).
	Copyright © 2018-2026 XigmaNAS® <info@xigmanas.com>.
	All rights reserved.

	Exec+ v1.02-000 - Copyright 2001-2003, All rights reserved
	Created by technologEase (http://www.technologEase.com).

	Redistribution and use in source and binary forms, with or without
	modification, are permitted provided that the following conditions are met:

	1. Redistributions of source code must retain the above copyright notice, this
	   list of conditions and the following disclaimer.

	2. Redistributions in binary form must reproduce the above copyright notice,
	   this list of conditions and the following disclaimer in the documentation
	   and/or other materials provided with the distribution.

	THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS "AS IS" AND
	ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE IMPLIED
	WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE
	DISCLAIMED. IN NO EVENT SHALL THE COPYRIGHT OWNER OR CONTRIBUTORS BE LIABLE FOR
	ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL DAMAGES
	(INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR SERVICES;
	LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER CAUSED AND
	ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY, OR TORT
	(INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE OF THIS
	SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.

	The views and conclusions contained in the software and documentation are those
	of the authors and should not be interpreted as representing official policies
	of XigmaNAS®, either expressed or implied.
*/

namespace webterminal_ext;

use common\session;

//	the extension has its own catalogue, the one of XigmaNAS stays as it is
bindtextdomain('webterminal',dirname(__DIR__) . '/locale-webterminal');
bind_textdomain_codeset('webterminal','UTF-8');

/**
 *	Translation of a text of the extension, the one of XigmaNAS if the extension has none.
 */
function t(string $text): string {
	$own = dgettext('webterminal',$text);
	return $own === $text ? gettext($text) : $own;
}

/**
 *	Interactive terminals of the WebGUI.
 *
 *	A terminal is a ttyd process which listens on a socket in the file system, no network port
 *	is opened. The web server forwards /webterminal-ext/<slot>/ to it. ttyd only knows the path with a
 *	random secret, which is given to an administrator with a valid session. Each connection needs
 *	a token that can be used once.
 *	The shell runs in tmux: it goes on when the page is loaded again, and the browser connects to
 *	it again. The terminal belongs to the user, not to the login: after logging in again the user gets it
 *	back. The script webterminal-run disconnects the browsers when the user logs out, and ends the
 *	terminal when the user closes it or when its shell has waited too long for a command, see IDLE.
 */
class WebTerminal {
	public const DIRECTORY = '/var/run/webterminal-ext';
	public const SERVER = '/usr/local/bin/webterminal-ttyd';
	public const KEEPER = '/usr/local/bin/webterminal-tmux';
//	the same number as in webterminal-run and webterminal-init
	public const SLOTS = 16;
//	seconds without use after which a waiting shell is closed, 0 is never. The first is the default, as in webterminal-run.
	public const IDLE = [900,1800,3600,14400,28800,86400,0];
//	files in the directory of a terminal
	private const JAIL_FILE = '/jail';
	private const SOCKET_FILE = '/ttyd.sock';
	private const TOKEN_FILE = '/token';
	private const TMUX_FILE = '/tmux';
	private const NOWHERE = '/dev/null';

	/**
	 *	The script which serves a terminal, in the folder of the extension.
	 */
	private static function runner(): string {
		return dirname(__DIR__) . '/webterminal-run';
	}

	/**
	 *	@return bool True if the current user can open a terminal.
	 */
	public static function available(): bool {
		return session::is_admin() && is_executable(self::SERVER) && is_executable(self::KEEPER);
	}

	/**
	 *	Settings for webterminal.js.
	 */
	public static function settings(): string {
		return json_encode([
			'token' => session::get_authtoken(),
			'text' => [
				'terminal' => t('Terminal'),
				'newtab' => t('New terminal'),
				'search' => t('Search'),
				'previous' => t('Previous'),
				'next' => t('Next'),
				'minimize' => t('Minimize'),
				'maximize' => t('Maximize'),
				'restore' => t('Restore'),
				'float' => t('Floating window'),
				'dock' => t('Dock window'),
				'fullscreen' => t('Full screen'),
				'leavefullscreen' => t('Exit full screen'),
				'stop' => t('Stop'),
				'copy' => t('Copy'),
				'download' => t('Download as text'),
				'close' => t('Close'),
				'confirm' => t('Close the terminal? Anything still running in it will be stopped.'),
				'error' => t('Unable to open the terminal.'),
				'shortcut' => t('Keyboard shortcut to open or minimize the terminal.'),
				'change' => t('Click here, then press the keys you want. Esc keeps the current shortcut, Del removes it.'),
				'press' => t('Press the new shortcut'),
				'noshortcut' => t('No shortcut'),
				'keys' => t('Keyboard shortcut'),
				'settings' => t('Terminal settings'),
				'font' => t('Font'),
				'devicefont' => t('Font of this device'),
				'size' => t('Font size'),
				'defaultsize' => t('Reset to default size'),
				'wheel' => t('You can also hold Ctrl and scroll to change it.'),
				'theme' => t('Theme'),
				'auto' => t('Match system'),
				'light' => t('Light'),
				'dark' => t('Dark'),
				'colours' => t('Colors'),
				'readonly' => t('Read only'),
				'readonlyhint' => t('The terminal ignores anything you type or paste. This helps prevent accidents; it is not a security feature.'),
				'ctrl' => t('Ctrl'),
				'shift' => t('Shift'),
				'many' => t('There are already too many terminals open.'),
				'reconnect' => t('Press ⏎ to Reconnect'),
				'reconnecting' => t('Reconnecting...'),
				'reconnected' => t('Reconnected'),
				'disconnected' => t('Connection Closed'),
				'closetab' => t('Ctrl+W closes the tab of the browser, the terminal cannot get it. To delete a word press Alt+Backspace. In full screen, Chrome and Edge give Ctrl+W to the terminal.')
			]
		],JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
	}

	/**
	 *	@return int The open terminals, without those which are being closed.
	 */
	public static function running(): int {
		clearstatcache();
		return count(array_filter(glob(self::DIRECTORY . '/[0-9]*') ?: [],fn(string $directory) : bool => file_exists($directory . self::SOCKET_FILE) && !file_exists($directory . '/stop')));
	}

	private static function idle_file(): string {
		return dirname(__DIR__) . '/idle';
	}

	/**
	 *	@return int The chosen seconds, one of IDLE.
	 */
	public static function idle(): int {
		$seconds = trim((string)@file_get_contents(self::idle_file()));
		return ctype_digit($seconds) && in_array((int)$seconds,self::IDLE,true) ? (int)$seconds : self::IDLE[0];
	}

	/**
	 *	@param mixed $seconds One of IDLE, the open terminals follow within a minute.
	 *	@return bool False if it is not one of them or cannot be written.
	 */
	public static function set_idle(mixed $seconds): bool {
		return is_string($seconds) && ctype_digit($seconds) && in_array((int)$seconds,self::IDLE,true) && @file_put_contents(self::idle_file(),$seconds . "\n") !== false;
	}

	/**
	 *	@return string[] Names of the running jails.
	 */
	public static function jails(): array {
		exec('/usr/sbin/jls -q name 2> /dev/null',$names);
		return $names;
	}

	/**
	 *	Open a terminal.
	 *	@param string $jail Name of a running jail, empty for the server itself.
	 *	@return array url and id, or error
	 */
	public static function open(string $jail = ''): array {
		if($jail !== '' && !in_array($jail,self::jails(),true)):
			return ['error' => 'jail'];
		endif;
		$owner = self::owner();
		foreach(glob(self::DIRECTORY . '/[0-9]*') ?: [] as $directory):
			if(self::belongs($directory,$owner) && @file_get_contents($directory . self::JAIL_FILE) === $jail && !self::connected($directory)):
				return self::connection($directory);
			endif;
		endforeach;
		$old_umask = umask(0077);
		if(!is_dir(self::DIRECTORY)):
			@mkdir(self::DIRECTORY,0700);
		endif;
		$slot = self::reserve();
		if($slot === 0):
			umask($old_umask);
			return ['error' => 'many'];
		endif;
		$directory = self::DIRECTORY . '/' . $slot;
		$secret = bin2hex(random_bytes(16));
		foreach(['secret' => $secret,'jail' => $jail,'owner' => $owner] as $name => $value):
			file_put_contents($directory . '/' . $name,$value);
		endforeach;
		umask($old_umask);
//		it must not inherit the FastCGI socket of the web server
		exec(sprintf('/usr/sbin/daemon -f /bin/sh %s run %d < /dev/null > /dev/null 2>&1',escapeshellarg(self::runner()),$slot));
		for($i = 0;$i < 60 && !file_exists($directory . self::SOCKET_FILE);$i++):
			usleep(50000);
			clearstatcache();
		endfor;
		if(!file_exists($directory . self::SOCKET_FILE)):
			self::close($slot . '-' . $secret);
			return ['error' => 'start'];
		endif;
		return self::connection($directory);
	}

	/**
	 *	Connect again to a terminal of this user.
	 *	@param mixed $id
	 *	@return array url and id, or error
	 */
	public static function resume(mixed $id): array {
		$directory = self::directory($id);
		if($directory === '' || !self::belongs($directory,self::owner())):
			return ['error' => 'gone'];
		endif;
		return self::connection($directory);
	}

	/**
	 *	The terminals of this user, also those of an earlier login.
	 *	@return array[] id and jail of each one
	 */
	public static function mine(): array {
		clearstatcache();
		$owner = self::owner();
		$terminals = [];
		foreach(glob(self::DIRECTORY . '/[0-9]*') ?: [] as $directory):
			if(self::belongs($directory,$owner)):
				$terminals[] = ['id' => basename($directory) . '-' . file_get_contents($directory . '/secret'),'jail' => file_get_contents($directory . self::JAIL_FILE)];
			endif;
		endforeach;
		return $terminals;
	}

	/**
	 *	A new token for one connection.
	 */
	private static function connection(string $directory): array {
		$slot = basename($directory);
		$secret = file_get_contents($directory . '/secret');
		$token = bin2hex(random_bytes(16));
		$old_umask = umask(0077);
		file_put_contents($directory . self::TOKEN_FILE,$token);
//		the login which shows the terminal, webterminal-run disconnects when it ends
		file_put_contents($directory . '/session',self::session_file());
		umask($old_umask);
		return [
			'id' => $slot . '-' . $secret,
			'url' => sprintf('/webterminal-ext/%s/%s/',$slot,$secret),
			'argument' => $token,
			'jail' => file_get_contents($directory . self::JAIL_FILE)
		];
	}

	private static function session_file(): string {
		return sprintf('%s/sess_%s',rtrim(preg_replace('/^.*;/','',session_save_path()) ?: sys_get_temp_dir(),'/'),session_id());
	}

	private static function owner(): string {
		return (string)session::get_user_name();
	}

	private static function belongs(string $directory,string $owner): bool {
		return $owner !== '' && @file_get_contents($directory . '/owner') === $owner && file_exists($directory . self::SOCKET_FILE) && !file_exists($directory . '/stop');
	}

	/**
	 *	@return bool True if a browser shows the terminal, or is about to do it.
	 */
	private static function connected(string $directory): bool {
		if(file_exists($directory . self::TOKEN_FILE)):
			return time() - (int)@filemtime($directory . self::TOKEN_FILE) < 30;
		endif;
		exec(sprintf('%s -S %s list-clients 2> /dev/null',self::KEEPER,escapeshellarg($directory . self::TMUX_FILE)),$clients,$exitcode);
		return $exitcode !== 0 || $clients !== [];
	}

	/**
	 *	@param mixed $id
	 *	@return string Empty if there is no such terminal.
	 */
	private static function directory(mixed $id): string {
		if(!is_string($id) || preg_match('/\A([1-9]\d?)-([0-9a-f]{32})\z/',$id,$part) !== 1):
			return '';
		endif;
		$directory = self::DIRECTORY . '/' . $part[1];
		return hash_equals((string)@file_get_contents($directory . '/secret'),$part[2]) ? $directory : '';
	}

	/**
	 *	Close a terminal.
	 *	@param mixed $id
	 */
	public static function close(mixed $id): void {
		$directory = self::directory($id);
		if($directory !== ''):
			touch($directory . '/stop');
		endif;
	}

	/**
	 *	Write a command in a terminal of the server, without running it.
	 *	@param mixed $id
	 *	@param string $text One line.
	 *	@return bool False if no shell waits for a command: the running program would take the letters as its own.
	 */
	public static function write(mixed $id,string $text): bool {
		$directory = self::directory($id);
		if($directory === '' || !self::belongs($directory,self::owner()) || file_get_contents($directory . self::JAIL_FILE) !== '' || preg_match('/[[:cntrl:]]/',$text) === 1):
			return false;
		endif;
		$tmux = self::KEEPER . ' -S ' . escapeshellarg($directory . self::TMUX_FILE);
		if(preg_match('/\A-?(sh|csh|tcsh|bash|zsh|fish|ksh)\z/',trim((string)exec($tmux . " display-message -p '#{pane_current_command}' 2> /dev/null"))) !== 1):
			return false;
		endif;
		$process = proc_open([self::KEEPER,'-u','-S',$directory . self::TMUX_FILE,'send-keys','-l','--',$text],[['file',self::NOWHERE,'r'],['file',self::NOWHERE,'w'],['file',self::NOWHERE,'w']],$pipes);
		return is_resource($process) && proc_close($process) === 0;
	}

	/**
	 *	Creating the directory reserves the slot.
	 *	@return int 0 if all slots are in use.
	 */
	private static function reserve(): int {
		for($slot = 1;$slot <= self::SLOTS;$slot++):
			$directory = self::DIRECTORY . '/' . $slot;
			if(@mkdir($directory,0700)):
				return $slot;
			endif;
//			left behind, for example after a power failure
			$pid = (int)trim((string)@file_get_contents($directory . '/pid'));
			if($pid > 1):
				exec(sprintf('/bin/kill -0 %d 2> /dev/null',$pid),$output,$exitcode);
				$in_use = $exitcode === 0;
			else:
				$in_use = time() - (int)@filemtime($directory) < 30;
			endif;
			if(!$in_use):
				array_map('unlink',glob($directory . '/*') ?: []);
				if(@rmdir($directory) && @mkdir($directory,0700)):
					return $slot;
				endif;
			endif;
		endfor;
		return 0;
	}
}
