# Web Terminal extension for XigmaNAS

Version 1.0.0. A terminal of the NAS, or of a running jail, in the browser: tabs, search, themes.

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
   df /mnt/MYPOOL | grep -q ' /mnt/MYPOOL$' && mkdir -p /mnt/MYPOOL/extensions/webterminal && cd /mnt/MYPOOL/extensions/webterminal && fetch -qo - https://github.com/rucko24/xigmanas-webterminal/archive/refs/heads/main.tar.gz | tar -xzf - --strip-components 1 && ./webterminal-init install || echo "Not installed: check that /mnt/MYPOOL is a pool, and the errors above."
   ```

4. In the WebGUI, show the Extensions menu if you do not see it, in System > Advanced.
5. Open Extensions > Web Terminal.

The installation restarts the web server of the WebGUI. It adds one start task and one line in the
auxiliary parameters of System > General Setup.

`webterminal_ext.php?jail=name` opens a terminal of a running jail.

While XigmaNAS still includes `ttyd` and `tmux`, the extension uses them. It downloads its own
copies too, and uses those when XigmaNAS has none.

## Update and remove

- Newer version of the extension: run the install command again.
- Newer ttyd and tmux: `./webterminal-init update`, in the folder of the extension.
- Uninstall: `./webterminal-init remove`.

Tests: `cd tests && composer install && composer test`
