"""Build a clean internal-test ZIP from tested source, excluding credentials and runtime state."""
from pathlib import Path
from zipfile import ZipFile, ZIP_DEFLATED
import shutil, hashlib
root=Path(__file__).resolve().parents[1]
out=root/'dist';out.mkdir(exist_ok=True)
archive=out/'Farhan-CBT-0.1.0-alpha-internal.zip'
required=['composer.lock','package-lock.json','public/build/app.js','public/build/main.css','database/cbt.sql','README.md']
for file in required:
    if not (root/file).is_file(): raise RuntimeError(f'Missing build file: {file}')
skip={'node_modules','vendor','.git','dist','__pycache__'}
with ZipFile(archive,'w',ZIP_DEFLATED) as z:
    for p in sorted(root.rglob('*')):
        parts=p.relative_to(root).parts
        if not p.is_file() or any(x in skip for x in parts): continue
        if p.name.startswith('.env') and p.name!='.env.example': continue
        if parts[:2]==('storage','logs') and p.name!='.gitkeep': continue
        if parts[:2]==('storage','framework') and p.name!='.gitkeep': continue
        if parts[:2]==('bootstrap','cache') and p.name!='.gitkeep': continue
        z.write(p,'Farhan-CBT/'+str(p.relative_to(root)))
with ZipFile(archive) as z:
    assert z.testzip() is None
    names=z.namelist()
    assert all('Farhan-CBT/'+f in names for f in required)
    assert not any(n.endswith('/.env') or '/vendor/' in n or '/node_modules/' in n for n in names)
shutil.copyfile(root/'database/cbt.sql',out/'CBT_PostgreSQL.sql')
with (out/'SHA256SUMS.txt').open('w') as f:
    for p in (archive,out/'CBT_PostgreSQL.sql'):
        f.write(hashlib.sha256(p.read_bytes()).hexdigest()+'  '+p.name+'\n')
print('PASS ZIP integrity and SQL exported:',archive.name)
