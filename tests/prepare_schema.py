"""Create ONLY schema from a SQL dump on the disposable MySQL instance at :13317."""
from pathlib import Path
import argparse
import re
import shutil
import subprocess

parser = argparse.ArgumentParser()
parser.add_argument('--dump', required=True, type=Path)
parser.add_argument('--database', default='nro_admin_test2')
parser.add_argument('--mysql', default=shutil.which('mysql'))
args = parser.parse_args()
if not re.fullmatch(r'nro_admin_test[0-9]*', args.database): parser.error('Database name must begin with nro_admin_test and contain only an optional numeric suffix.')
if not args.mysql: parser.error('mysql client not found; pass --mysql with its path.')
text = args.dump.read_text(encoding='utf-8-sig')
creates = re.findall(r'^CREATE TABLE `[^`]+`\s*\(.*?^\)[^;]*;', text, re.M | re.S)
alters = re.findall(r'^ALTER TABLE `[^`]+`\s+.*?;', text, re.M | re.S)
if len(creates) != 65: parser.error('Expected the 65-table b_new.sql schema.')
normalized = []
for statement in creates:
    lines = []
    for line in statement.splitlines():
        if re.search(r'\b(?:long|medium|tiny)?text\b', line, re.I):
            line = re.sub(r"DEFAULT (('[^']*')|[0-9]+)", r'DEFAULT (\1)', line)
        lines.append(line)
    normalized.append('\n'.join(lines))
# CREATE DATABASE deliberately fails if it already exists. Never drop an existing schema.
sql = 'CREATE DATABASE `' + args.database + "` CHARACTER SET utf8mb4; USE `" + args.database + "`; SET SESSION sql_mode='NO_AUTO_VALUE_ON_ZERO';\n" + '\n'.join(normalized + alters)
subprocess.run([args.mysql, '--host=127.0.0.1', '--port=13317', '--user=root', '--default-character-set=utf8mb4'], input=sql, encoding='utf-8', check=True)
root = Path(__file__).resolve().parents[1]
config = root / '.runtime' / 'test-config.properties'
config.parent.mkdir(parents=True, exist_ok=True)
config.write_text('database.host=127.0.0.1\ndatabase.port=13317\ndatabase.name=' + args.database + '\ndatabase.user=root\ndatabase.pass=\nserver.port=14449\n', encoding='ascii')
print('Created 65 empty tables and test config. No account/player rows imported.')
