#!/usr/bin/env python3
"""Write webterminal.mo next to each webterminal.po, like msgfmt. Run it after changing a .po file."""
import ast
import pathlib
import struct


def read(po):
    texts, key, value, last = {}, None, None, None
    for line in po.read_text(encoding='utf-8').splitlines() + ['msgid ""']:
        if line.startswith('msgid '):
            if key is not None:
                texts[key] = value
            key, value, last = ast.literal_eval(line[6:]), '', 'id'
        elif line.startswith('msgstr '):
            value, last = ast.literal_eval(line[7:]), 'str'
        elif line.startswith('"'):
            if last == 'id':
                key += ast.literal_eval(line)
            else:
                value += ast.literal_eval(line)
    return texts


def write(texts, mo):
    keys = sorted(texts)
    ids = [k.encode() for k in keys]
    strs = [texts[k].encode() for k in keys]
    count = len(keys)
    position = 28 + 16 * count
    tables = [b'', b'']
    data = b''
    for table, items in enumerate((ids, strs)):
        for item in items:
            tables[table] += struct.pack('<II', len(item), position + len(data))
            data += item + b'\0'
    header = struct.pack('<7I', 0x950412de, 0, count, 28, 28 + 8 * count, 0, 0)
    mo.write_bytes(header + tables[0] + tables[1] + data)


for po in pathlib.Path(__file__).parent.glob('*/LC_MESSAGES/webterminal.po'):
    write(read(po), po.with_suffix('.mo'))
