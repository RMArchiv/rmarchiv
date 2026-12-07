'use strict';
// Deliberately narrow preventive control: new literal credential assignments
// in tracked configuration, plus well-known token/private-key forms. This
// is not a full secret scanner or a claim that existing history is clean.
// Only print rule, path and line, never the matched value or Git stderr.
const fs=require('node:fs');
const {execFileSync}=require('node:child_process');

const configFile=file=>/(?:^|\/)\.env(?:\.[^/]+)?$|(?:^|\/)Dockerfile(?:\.[^/]+)?$|\.(?:ya?ml|json|toml|ini|conf|properties|env)$/i.test(file);
const canonical=key=>key.replace(/([a-z0-9])([A-Z])/g,'$1_$2').replace(/-/g,'_').toUpperCase();
function sensitiveKey(key){
 const name=canonical(key);
 // Boolean configuration switches, not credential values.
 if(/^(?:MYSQL|MARIADB)_(?:RANDOM_ROOT_PASSWORD|ALLOW_EMPTY_PASSWORD|ALLOW_EMPTY_ROOT_PASSWORD)$/.test(name))return false;
 return /(?:^|_)(?:PASSWORD|PASSWD|PASS|SECRET|TOKEN|API_KEY|PRIVATE_KEY|ACCESS_KEY|CLIENT_SECRET|APP_KEY|AUTHORIZATION|CREDENTIALS)$/.test(name);
}
function stripComment(value){
 let quote='', escaped=false;
 for(let i=0;i<value.length;i++){
  const c=value[i];
  if(escaped){escaped=false;continue;}
  if(quote==='\"'&&c==='\\'){escaped=true;continue;}
  if(quote){if(c===quote)quote='';continue;}
  if(c==='\"'||c==="'"){quote=c;continue;}
  if(c==='#'&&(i===0||/\s/.test(value[i-1])))return value.slice(0,i).trim();
 }
 return value.trim();
}
function safeValue(raw,file){
 let value=stripComment(raw).trim();
 if(value==='')return true;
 const quote=value[0];
 if((quote==='"'||quote==="'")&&value.at(-1)===quote)value=value.slice(1,-1);
 if(value==='')return true;
 if((quote!=='"'&&quote!=="'")&&/^(?:null|~)$/i.test(value))return true;
 // A literal fallback is NOT safe. Empty fallback and required-variable
 // diagnostics are allowed, as are GitHub secret/variable expressions.
 if(quote==="'"&&/(?:^|\/)\.env(?:\.|$)/i.test(file))return false;
 return /^\$[A-Za-z_][A-Za-z0-9_]*$/.test(value)||
  /^\$\{[A-Za-z_][A-Za-z0-9_]*(?:(?::?-)|(?::?\?)[^{}\r\n]*)?\}$/.test(value)||
  /^\$\{\{\s*(?:secrets|vars|env)\.[A-Za-z_][A-Za-z0-9_]*\s*\}\}$/.test(value);
}
function splitFlow(raw){
 // Split a YAML/JSON flow mapping/list while respecting quoted strings and
 // env/GitHub expressions. Braces inside references must stay in the value.
 const parts=[];let start=0,quote='',escaped=false,depth=0;
 for(let i=0;i<raw.length;i++){
  const c=raw[i];
  if(escaped){escaped=false;continue;}
  if(quote){if(c==='\\'&&quote==='"')escaped=true;else if(c===quote)quote='';continue;}
  if(c==='"'||c==="'"){quote=c;continue;}
  if(c==='{'&&raw[i-1]==='$'){depth++;continue;}
  if(depth){if(c==='{')depth++;if(c==='}')depth--;continue;}
  if(c==='{'||c==='['||c==='}'||c===']'||c===','){
   parts.push(raw.slice(start,i));start=i+1;
  }
 }
 parts.push(raw.slice(start));
 return parts;
}
function assignments(line,file){
 let text=stripComment(line.trim());
 if(/\.json$/i.test(file))text=text.replace(/,\s*$/,'');
 if(!text||text.startsWith('#'))return [];
 // Only split actual flow collections. In ordinary assignments a comma
 // belongs to the scalar and must not hide a literal suffix.
 const flow=/^(?:[\[{]|[\w-]+\s*:\s*[\[{]|-\s*[\[{])/.test(text);
 const segments=flow?splitFlow(text):[text];
 const found=[];
 for(let segment of segments){
  segment=segment.trim().replace(/^-\s+/,'').replace(/^(?:export|ENV|ARG)\s+/,'');
  // Quoted list entries are used by Compose: - "MYSQL_PASSWORD=...".
  if((segment[0]==='"'||segment[0]==="'")&&segment.at(-1)===segment[0]&&/^[A-Za-z_][\w-]*=/.test(segment.slice(1,-1)))segment=segment.slice(1,-1);
  const m=/^["']?([A-Za-z_][\w-]*)["']?\s*([:=])\s*(.*?)\s*$/.exec(segment);
  if(m&&sensitiveKey(m[1]))found.push({key:canonical(m[1]),raw:m[3],separator:m[2]});
  else if(/^(?:ENV|ARG)\s+/.test(text)){
   const legacy=/^([A-Za-z_][\w-]*)\s+(.+)$/.exec(segment);
   if(legacy&&sensitiveKey(legacy[1]))found.push({key:canonical(legacy[1]),raw:legacy[2],separator:'='});
  }
 }
 return found;
}
const knownSecret=/(?:-----BEGIN (?:[A-Z]+ )?PRIVATE KEY-----|(?:gh[pousr]_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{40,}|AKIA[A-Z0-9]{16}|xox[baprs]-[A-Za-z0-9-]{15,}))/;
function scan(file,content,added){
 const lines=content.split(/\r?\n/),findings=[];
 const report=(line,rule,key)=>findings.push({file,line,rule,...(key?{key}:{})});
 for(let i=0;i<lines.length;i++){
  const line=lines[i],lineNo=i+1;
  if(added.has(lineNo)&&knownSecret.test(line))report(lineNo,'known-secret-form');
  if(!configFile(file))continue;
  for(const a of assignments(line,file)){
   let end=i;
   // For an empty mapping or block scalar, include continuation lines in
   // change detection. This also catches edits below an unchanged key.
   if(a.separator===':'&&(!a.raw||/^[|>][-+0-9]*$/.test(a.raw))){
    const indent=line.match(/^\s*/)[0].length;
    for(let j=i+1;j<lines.length;j++){
     const next=lines[j];
     if(!next.trim()||next.trimStart().startsWith('#')){end=j;continue;}
     if(next.match(/^\s*/)[0].length<=indent)break;
     end=j;
    }
   }
   let touched=false;for(let j=i;j<=end;j++)if(added.has(j+1)){touched=true;break;}
   if(!touched)continue;
   if(!safeValue(a.raw,file)||(!a.raw&&lines.slice(i+1,end+1).some(l=>l.trim()&&!l.trimStart().startsWith('#'))))report(lineNo,'literal-credential',a.key);
  }
 }
 return findings;
}
function addedLines(patch){
 const added=new Set();let line=0,inHunk=false;
 for(const row of patch.split('\n')){
  const h=/^@@ -\d+(?:,\d+)? \+(\d+)(?:,\d+)? @@/.exec(row);
  if(h){line=Number(h[1]);inHunk=true;continue;}
  if(!inHunk)continue;
  if(row.startsWith('+')){added.add(line++);continue;}
  if(row.startsWith(' ')){line++;continue;}
  if(row.startsWith('-')||row.startsWith('\\'))continue;
  inHunk=false;
 }
 return added;
}
function git(root,...args){
 return execFileSync('git',['--literal-pathspecs',...args],{cwd:root,encoding:'utf8',maxBuffer:64*1024*1024,stdio:['ignore','pipe','pipe']});
}
function scanRange(root,base,head){
 if(!/^[a-f0-9]{40}$/.test(base)||! /^[a-f0-9]{40}$/.test(head)||/^0+$/.test(base)||/^0+$/.test(head))throw Error('Missing or invalid exact Git comparison range');
 for(const sha of [base,head])git(root,'cat-file','-e',sha+'^{commit}');
 git(root,'merge-base',base,head);
 const commits=git(root,'rev-list','--reverse','--topo-order',base+'..'+head).trim().split('\n').filter(Boolean);
 const findings=[];
 for(const commit of commits){
  const parents=git(root,'rev-list','--parents','-n','1',commit).trim().split(' ');
  // The range has a common ancestor, so a root commit cannot be introduced.
  if(parents.length<2)throw Error('Unexpected root in comparison range');
  const parent=parents[1];
  const files=git(root,'diff','--name-only','-z','--diff-filter=AMT','--no-renames',parent,commit,'--').split('\0').filter(Boolean);
  for(const file of files){
   const patch=git(root,'diff','--no-ext-diff','--no-textconv','--no-color','--no-renames','--unified=0',parent,commit,'--',file);
   const added=addedLines(patch);
   if(!added.size)continue;
   const content=git(root,'show',commit+':'+file);
   for(const hit of scan(file,content,added))findings.push({commit,...hit});
  }
 }
 return {commits:commits.length,findings};
}
if(require.main===module){
 try{
  const result=scanRange(process.cwd(),process.argv[2]||'',process.argv[3]||'');
  for(const f of result.findings)console.error(JSON.stringify(f));
  if(result.findings.length){console.error('New credential-shaped configuration or secret form detected. Values redacted.');process.exitCode=1;}
  else console.log('New configuration credential guard passed across '+result.commits+' introduced commits.');
 }catch{
  console.error('Configuration credential guard could not verify the exact Git range. Values redacted.');process.exitCode=1;
 }
}
module.exports={scan,scanRange,addedLines};
