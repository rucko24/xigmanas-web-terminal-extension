#!/bin/sh
#
# The web server takes the lines of the extension, and a terminal starts, answers and closes,
# with the real lighttpd, ttyd and tmux. For a throwaway machine (CI, a jail), as root. It
# refuses to run where there is a XigmaNAS or the extension. Usage: sh tests/freebsd.sh
#
set -eu

ext=$( cd "$( dirname "$0" )/.." && pwd )
run=/var/run/webterminal-ext
slot=${run}/1
work=$( mktemp -d /tmp/webterminal-test.XXXXXX )

fail() { echo "FAILED: $1"; exit 1; }

if [ -e /etc/prd.name ] || [ -e ${run} ] || [ -e /usr/local/bin/webterminal-ttyd ]; then
	echo "This is a XigmaNAS or has the extension, nothing is touched."
	rmdir "${work}"
	exit 1
fi
for name in lighttpd ttyd tmux curl; do
	command -v ${name} > /dev/null || env ASSUME_ALWAYS_YES=yes pkg install -q ${name}
done

pid=""
cleanup()
{
	[ -z "${pid}" ] || kill ${pid} 2> /dev/null || true
	rm -rf "${work}" ${run} /usr/local/bin/webterminal-ttyd /usr/local/bin/webterminal-tmux
}
trap cleanup EXIT

# the web server
{
	echo "server.document-root = \"${work}\""
	echo 'server.modules = ()'
	WT_ROOT="${work}" sh "${ext}/webterminal-init" conf
} > "${work}/lighttpd.conf"
lighttpd -tt -f "${work}/lighttpd.conf" || fail "lighttpd refuses the configuration"
if lighttpd -tt -f "${work}/lighttpd.conf" 2>&1 | grep -q 'unknown config-key'; then
	fail "lighttpd ignores a line of the configuration"
fi

# a terminal, as the page of the extension starts it
ln -s "$( command -v ttyd )" /usr/local/bin/webterminal-ttyd
ln -s "$( command -v tmux )" /usr/local/bin/webterminal-tmux
mkdir -p ${slot}
echo secret > ${slot}/secret
echo token > ${slot}/token
: > ${slot}/jail
sh "${ext}/webterminal-run" run 1 > "${work}/run.log" 2>&1 &
pid=$!
seconds=0
while [ ! -S ${slot}/ttyd.sock ]; do
	seconds=$(( seconds + 1 ))
	[ ${seconds} -le 10 ] || { cat "${work}/run.log"; fail "ttyd does not listen"; }
	sleep 1
done
answer()
{
	curl -s -o /dev/null -w '%{http_code}' --unix-socket ${slot}/ttyd.sock "http://localhost$1"
}
[ "$( answer /webterminal-ext/1/secret/ )" = 200 ] || fail "the terminal does not answer"
[ "$( answer /webterminal-ext/1/other/ )" != 200 ] || fail "it answers without the secret"

# closed by the page
touch ${slot}/stop
seconds=0
while kill -0 ${pid} 2> /dev/null; do
	seconds=$(( seconds + 1 ))
	[ ${seconds} -le 10 ] || fail "the terminal does not close"
	sleep 1
done
pid=""
[ ! -e ${slot} ] || fail "the folder of the terminal stays"
echo OK
