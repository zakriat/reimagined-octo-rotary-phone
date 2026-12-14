"""Create clean source/deployment archives without local secrets or records."""
from pathlib import Path
import shutil, zipfile, json
root=Path(__file__).resolve().parents[1]
stage=Path('/tmp/mld-crm-release')
stage.mkdir(exist_ok=True)
allowed=['app','bootstrap','config','database','public','resources','routes','storage','tests','scripts','.editorconfig','.env.example','.gitattributes','.gitignore','artisan','composer.json','composer.lock','phpunit.xml','README.md','VERIFICATION.md','verification-preview.png']
def include(p):
 rel=p.relative_to(root)
 if rel.parts[0]=='storage':return p.name=='.gitignore'
 if str(rel).startswith('bootstrap/cache/'):return p.name=='.gitignore'
 if p.suffix in ['.sqlite','.sqlite-shm','.sqlite-wal']:return False
 return True
for item in allowed:
 src=root/item
 if not src.exists():continue
 files=src.rglob('*') if src.is_dir() else [src]
 for path in files:
  if path.is_file() and include(path):
   dest=stage/path.relative_to(root);dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(path,dest)
for folder in ['storage/app/private','storage/app/public','storage/framework/cache/data','storage/framework/sessions','storage/framework/views','storage/logs','bootstrap/cache']:(stage/folder).mkdir(parents=True,exist_ok=True)
exports=root/'deliverables';exports.mkdir(exist_ok=True)
with zipfile.ZipFile(exports/'ML_Doctors_Laravel13_Source.zip','w',zipfile.ZIP_DEFLATED) as z:
 for p in stage.rglob('*'):
  if p.is_file() and 'vendor' not in p.relative_to(stage).parts:z.write(p,Path('ml-doctors-crm')/p.relative_to(stage))
print(stage)
