"""Exercise the per-key lock across independent PHP processes, with disposable keys."""
from pathlib import Path
from concurrent.futures import ThreadPoolExecutor
import json
import os
import shutil
import subprocess
import tempfile

root = Path(__file__).resolve().parents[1]
folder = Path(tempfile.mkdtemp(prefix='auth-race-', dir=root / '.runtime'))
env = os.environ.copy()
env['NRO_ADMIN_KEY_DIR'] = str(folder)
env['NRO_ADMIN_RUNTIME'] = str(folder)
try:
    (folder / '.panel-key-1').write_text('a' * 48)
    (folder / '.panel-key-2').write_text('b' * 48)
    def claim(index):
        code = "require " + json.dumps((root / 'AdminAuth.php').as_posix()) + ";$i=AdminAuth::identity(str_repeat('a',48));echo AdminAuth::claim($i,'worker-" + str(index) + "')?'1':'0';"
        result = subprocess.run(['php', '-r', code], env=env, text=True, capture_output=True, check=True)
        return result.stdout.strip()
    with ThreadPoolExecutor(max_workers=12) as pool: results = list(pool.map(claim, range(12)))
    assert results.count('1') == 1 and results.count('0') == 11, results
    print(json.dumps({'concurrentClients': 12, 'accepted': 1, 'rejected': 11}))
finally:
    # Only this script's freshly-created child directory can be removed.
    assert folder.resolve().parent == (root / '.runtime').resolve() and folder.name.startswith('auth-race-')
    shutil.rmtree(folder)
