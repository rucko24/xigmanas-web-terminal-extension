<?php
/*
	Loaded by PHP before every page of the WebGUI (.user.ini), it adds the floating terminal to the
	pages of an administrator. A failure here must never break a page.
*/

namespace webterminal_ext;

/**
 *	@param string $html A page, or a part of it.
 *	@param string $head What the terminal needs.
 *	@return string The page with the terminal before its end, unchanged if it is not the end of a
 *	page with jQuery, or if the page has the terminal already.
 */
function page_with_terminal(string $html,string $head,bool &$jquery): string {
	$jquery = $jquery || stripos($html,'jquery') !== false;
	$end = strripos($html,'</body>');
	if($end === false || !$jquery || str_contains($html,'<meta name="webterminal-ext"')):
		return $html;
	endif;
	return substr_replace($html,$head,$end,0);
}

/**
 *	@return string Empty if the current user does not get a terminal.
 */
function terminal_head(): string {
	if(!class_exists('common\\session') || !WebTerminal::available() || empty($_SESSION['authtoken'])):
		return '';
	endif;
	foreach(headers_list() as $header):
		if(stripos($header,'content-type:') === 0 && stripos($header,'text/html') === false):
			return '';
		endif;
	endforeach;
	$version = rawurlencode(trim((string)@file_get_contents(dirname(__DIR__) . '/version')));
	return sprintf('<meta name="webterminal-ext" content="%s">',htmlspecialchars(WebTerminal::settings(),ENT_QUOTES))
		. sprintf('<link href="/ext/webterminal/css/webterminal.css?v=%s" rel="stylesheet" type="text/css">',$version)
		. sprintf('<script src="/ext/webterminal/js/webterminal.js?v=%s"></script>',$version);
}

require_once __DIR__ . '/webterminal-lib.inc';

if(PHP_SAPI !== 'cli'):
	$jquery = false;
//	in parts of 64 KiB, a large download must not stay in memory
	ob_start(function(string $html) use (&$jquery): string {
		try {
			if(stripos($html,'</body>') === false):
				$jquery = $jquery || stripos($html,'jquery') !== false;
				return $html;
			endif;
			$head = terminal_head();
			return $head === '' ? $html : page_with_terminal($html,$head,$jquery);
		} catch(\Throwable) {
			return $html;
		}
	},65536);
endif;
