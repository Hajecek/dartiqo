#!/bin/sh
# Oznámí místní Dartiqo v síti. V TXT je aktuální IPv4, ať telefon nesahá na fe80::.
host="$(scutil --get LocalHostName 2>/dev/null)"
if [ -z "$host" ]; then
    host="$(hostname -s)"
fi

address() {
    ipconfig getifaddr en0 2>/dev/null || ipconfig getifaddr en1 2>/dev/null
}

while true; do
    ip="$(address)"
    if [ -z "$ip" ]; then
        sleep 2
        continue
    fi
    /usr/bin/dns-sd -R Dartiqo _dartiqo._tcp local 80 "path=/dartiqo" "host=${host}.local" "ip=${ip}" &
    pid=$!
    while kill -0 "$pid" 2>/dev/null; do
        sleep 5
        now="$(address)"
        if [ "$now" != "$ip" ]; then
            kill "$pid" 2>/dev/null
            wait "$pid" 2>/dev/null
            break
        fi
    done
    wait "$pid" 2>/dev/null
done
