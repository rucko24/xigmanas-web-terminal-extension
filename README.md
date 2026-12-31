[![release](https://img.shields.io/github/v/release/rucko24/xigmanas-web-terminal-extension)](https://github.com/rucko24/xigmanas-web-terminal-extension/releases/latest)
[![ci](https://github.com/rucko24/xigmanas-web-terminal-extension/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/rucko24/xigmanas-web-terminal-extension/actions/workflows/ci.yml)

---

# Web Terminal extension for XigmaNAS

Version 1.3.7. A terminal of the NAS, or of a running jail, in the browser: tabs, search, themes.

<img width="1853" height="989" alt="1" src="https://github.com/user-attachments/assets/bd183784-c462-4072-b0e8-0e5cacd62040" />

## Requirements

- XigmaNAS with internet access.
- A ZFS pool or disk for the extension, it has to survive a reboot.

## Install

1. Open a shell on the NAS as root, for example over SSH.
2. Look up the name of your pool or disk, it is what is mounted under `/mnt`:

   ```sh
   zpool list
   ```

3. Run this command, writing your name instead of `MYPOOL` in the three places:

   ```sh
   df /mnt/MYPOOL | grep -q ' /mnt/MYPOOL$' && mkdir -p /mnt/MYPOOL/extensions/webterminal && cd /mnt/MYPOOL/extensions/webterminal && fetch -qo - https://github.com/rucko24/xigmanas-web-terminal-extension/archive/refs/heads/main.tar.gz | tar -xzf - --strip-components 1 && ./webterminal-init install || echo "Not installed: check that /mnt/MYPOOL is a pool, and the errors above."
   ```

4. In the WebGUI, show the Extensions menu if you do not see it, in System > Advanced.
5. Open Extensions > Web Terminal.

The terminal stays at the bottom of every page, or in a window of its own, until you close its
tabs. Alt+Shift+C opens and minimizes it. For this the extension writes `.user.ini` and
`webterminal-inject.php` in `/usr/local/www`, no file of XigmaNAS is changed.

The installation restarts the web server of the WebGUI. It adds one start task and one line in the
auxiliary parameters of System > General Setup.

`webterminal_gui.php?jail=name` opens a terminal of a running jail.

While XigmaNAS still includes `ttyd` and `tmux`, the extension uses them. It downloads its own
copies too, and uses those when XigmaNAS has none.

## Translations

The texts are in `locale-webterminal/<language>/LC_MESSAGES/webterminal.po`, now in Spanish and
French. After changing one, or adding a language, run `python3 locale-webterminal/compile.py` to write
the `.mo` files.

## Maintenance

The tab Maintenance of Extensions > Web Terminal shows the state of the extension, updates it from GitHub, updates `ttyd` and `tmux` from FreeBSD,
closes the terminals and uninstalls it, with the folder if you want. A folder with other files in it is not
deleted.

## Warnings

`./webterminal-init check` prints what would keep the terminal from working. It runs when the
extension is installed and at each start (system log), and on the page Extensions > Web Terminal.
If the folder of the extension is missing, the pages of the WebGUI load without the terminal and
show a warning to administrators. No mail is sent.

## Update and remove

- Newer version of the extension: run the install command again.
- Newer ttyd and tmux: `./webterminal-init update`, in the folder of the extension.
- Uninstall: `./webterminal-init remove`.

Tests: `cd tests && composer install && composer test`
