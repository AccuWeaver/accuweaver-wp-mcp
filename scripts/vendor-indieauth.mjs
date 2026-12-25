#!/usr/bin/env node
// Usage: node scripts/vendor-indieauth.mjs [--source <git repo>] [--ref <ref>] [--check | --adapter | --check-adapter]
// Copies the allowlisted files of the AccuWeaver IndieAuth fork at a pinned commit into
// accuweaver-wp-mcp/lib/indieauth/ and writes VERSION.txt. The pin lives in indieauth-pin.json
// ({ source, ref, sha, url }); url (optional, public) is written to VERSION.txt instead of the local source path.
// --adapter rewrites the text domain of lib/mcp-adapter after an adapter upgrade; --check-adapter fails if any 'mcp-adapter' gettext domain remains.
// The WordPress.org packaging patches (applyPatches) are applied to every extract, so --check compares patched copies. Without --check the ref (default: the pin's ref) is resolved to a SHA and the pin is
// rewritten. With --check the pinned SHA is re-extracted and any difference from the checked-in copy fails.
import { execFileSync } from 'node:child_process';
import { cpSync, existsSync, mkdtempSync, mkdirSync, readFileSync, readdirSync, rmSync, statSync, writeFileSync } from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { PLUGIN_REL, REPO_ROOT } from './plugin-version.mjs';
export const PIN_FILE = 'indieauth-pin.json';
export const DEST_REL = `${PLUGIN_REL}/lib/indieauth`;
export const ALLOWLIST = ['indieauth.php', 'includes', 'templates', 'lib', 'js', 'languages', 'LICENSE.md'];
const SHA_RE = /^[0-9a-f]{40}$/;
function git(source, args, opts = {}) {
  return execFileSync('git', ['-C', source, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'], ...opts });
}
export function readPin(root = REPO_ROOT) {
  return JSON.parse(readFileSync(path.join(root, PIN_FILE), 'utf8'));
}
function walk(dir, base = dir) {
  return readdirSync(dir)
    .sort()
    .flatMap((n) => {
      const full = path.join(dir, n);
      return statSync(full).isDirectory() ? walk(full, base) : [path.relative(base, full).split(path.sep).join('/')];
    });
}
export const TEXT_DOMAIN = 'accuweaver-wp-mcp';
export const PATCHES =
  'ABSPATH guard added to every PHP file without one; text domain indieauth rewritten to accuweaver-wp-mcp; ' +
  'unused cURL function Mf2\\fetch() removed and parse_url() replaced by wp_parse_url() in lib/mf2/Parser.php; ' +
  'LICENSE.md copyright placeholders filled in';

export function versionText({ ref, sha, version, source }) {
  return (
    `Ref:     ${ref}\nSHA:     ${sha}\nVersion: ${version}\nSource:  ${source}\n` +
    `License: MIT (see LICENSE.md)\nPatches: ${PATCHES}\n`
  );
}

const I18N_FUNCS = [
  '__', '_e', '_x', '_ex', '_n', '_nx', '_n_noop', '_nx_noop', 'esc_html__', 'esc_html_e', 'esc_html_x',
  'esc_attr__', 'esc_attr_e', 'esc_attr_x',
];

/** Rewrites the text domain argument (last argument, default 'indieauth') of gettext calls in PHP source. */
export function rewriteTextDomain(src, from = 'indieauth') {
  const re = new RegExp(`(?<![\\w$>:])(?:${I18N_FUNCS.join('|')})\\s*\\(`, 'g');
  const code = blankComments(src); // same length as src, so offsets are shared
  const edits = [];
  let m;
  while ((m = re.exec(code))) {
    let depth = 1;
    let i = m.index + m[0].length;
    let argStart = i;
    let quote = null;
    for (; i < code.length && depth > 0; i++) {
      const c = code[i];
      if (quote) {
        if (c === '\\') i++;
        else if (c === quote) quote = null;
      } else if (c === "'" || c === '"') quote = c;
      else if (c === '(' || c === '[') depth++;
      else if (c === ')' || c === ']') depth--;
      else if (c === ',' && depth === 1) argStart = i + 1;
    }
    const last = code.slice(argStart, i - 1);
    const t = last.trim();
    if (t === `'${from}'` || t === `"${from}"`) {
      const at = argStart + last.indexOf(t);
      edits.push([at, at + t.length]);
    }
  }
  let out = src;
  for (const [a, b] of edits.reverse()) out = out.slice(0, a) + `'${TEXT_DOMAIN}'` + out.slice(b);
  return out;
}

/** Replaces // , # and block comments (string-aware) with spaces, keeping newlines and the length of `src`. */
function blankComments(src) {
  const out = src.split('');
  const blank = (from, to) => {
    for (let k = from; k < to; k++) if (out[k] !== '\n') out[k] = ' ';
  };
  let quote = null;
  for (let i = 0; i < src.length; i++) {
    const c = src[i];
    if (quote) {
      if (c === '\\') i++;
      else if (c === quote) quote = null;
    } else if (c === "'" || c === '"') quote = c;
    else if (c === '/' && src[i + 1] === '*') {
      const end = src.indexOf('*/', i + 2);
      const to = end === -1 ? src.length : end + 2;
      blank(i, to);
      i = to - 1;
    } else if ((c === '/' && src[i + 1] === '/') || (c === '#' && src[i + 1] !== '[')) {
      const end = src.indexOf('\n', i);
      const to = end === -1 ? src.length : end;
      blank(i, to);
      i = to - 1;
    }
  }
  return out.join('');
}
/** Throws when a gettext call with text domain `domain` is still present. Uses a regex, independent of the rewrite scanner. */
export function assertNoTextDomain(src, domain, label = 'file') {
  const re = new RegExp(`(?<![\\w$>:])(?:${I18N_FUNCS.join('|')})\\s*\\((?:[^;()]|\\([^()]*\\))*?,\\s*(['"])${domain}\\1\\s*\\)`, 's');
  if (re.test(blankComments(src))) throw new Error(`${label}: gettext call with text domain '${domain}' left after patch`);
}
const GUARD = "if ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}";

/** Adds a direct-access guard after the namespace and use statements (or at the top) of a PHP file without one. */
export function addAbspathGuard(src) {
  if (/defined\s*\(\s*['"]ABSPATH['"]\s*\)/.test(src)) return src;
  if (!src.startsWith('<?php')) return `<?php\n${GUARD}\n?>\n${src}`;
  const lines = src.split('\n');
  const trail = String.raw`\s*(?:(?:\/\/|#).*|\/\*.*\*\/)?\s*$`;
  const find = (re) => lines.findIndex((l) => re.test(l));
  const decl = find(new RegExp(String.raw`^declare\s*\([^)]*\)\s*;` + trail));
  const braced = find(new RegExp(String.raw`^namespace\b[^;{]*\{` + trail));
  const ns = find(new RegExp(String.raw`^namespace\s+[^;{]+;` + trail));
  if (/^\s*declare\s*\(/m.test(src) && decl === -1) throw new Error('addAbspathGuard: unsupported declare() statement');
  if (/^\s*namespace\b/m.test(src) && braced === -1 && ns === -1) throw new Error('addAbspathGuard: unsupported namespace statement');
  if (braced !== -1) {
    lines.splice(braced + 1, 0, GUARD);
    return lines.join('\n');
  }
  if (ns !== -1) {
    let at = ns + 1;
    for (let i = at; i < lines.length; i++) {
      if (/^use\s+[^;]+;\s*$/.test(lines[i])) at = i + 1;
      else if (lines[i].trim() !== '') break;
    }
    lines.splice(at, 0, GUARD);
    return lines.join('\n');
  }
  if (decl !== -1) {
    lines.splice(decl + 1, 0, GUARD);
    return lines.join('\n');
  }
  if (!/^<\?php[ \t]*(\n|$)/.test(src)) throw new Error('addAbspathGuard: code on the opening <?php line');
  return src.replace(/^<\?php[ \t]*\n?/, `<?php\n${GUARD}\n`);
}
/** Removes the unused cURL-based Mf2\fetch() (and its docblock) and uses wp_parse_url() in php-mf2. */
export function patchMf2(src) {
  const out = src
    .replace(/\n\/\*\*\n \* Fetch microformats2\n[\s\S]*?\nfunction fetch\([\s\S]*?\n}\n/, '\n')
    .replace(/(?<![\w>:\\])parse_url\(/g, '\\wp_parse_url(');
  if (/curl_/.test(out.replace(/^\s*(\*|\/\/).*$/gm, ''))) throw new Error('lib/mf2/Parser.php: cURL code left after patch');
  return out;
}

let phpMissing = false;
/** Runs `php -l` on a patched file and throws on a parse error. Skipped with a message when php is not installed. */
function phpLint(full, label) {
  if (phpMissing) return;
  try {
    execFileSync('php', ['-l', full], { stdio: ['ignore', 'pipe', 'pipe'] });
  } catch (e) {
    if (e.code === 'ENOENT') {
      phpMissing = true;
      console.warn('vendor-indieauth: php not found, skipping php -l of patched files');
      return;
    }
    throw new Error(`${label}: php -l failed after patch: ${String(e.stdout || e.stderr || e.message).trim()}`);
  }
}
/** Applies the WordPress.org packaging patches (listed in PATCHES) to an extracted copy in `out`. */
export function applyPatches(out) {
  for (const f of walk(out)) {
    const full = path.join(out, f);
    if (f.endsWith('.php')) {
      let src = readFileSync(full, 'utf8');
      let next = addAbspathGuard(rewriteTextDomain(src));
      if (f === 'indieauth.php') next = next.replace(/^(\s*\*\s*Text Domain:\s*)indieauth\s*$/m, `$1${TEXT_DOMAIN}`);
      if (f === 'lib/mf2/Parser.php') next = patchMf2(next);
      assertNoTextDomain(next, 'indieauth', f);
      if (next !== src) writeFileSync(full, next);
      phpLint(full, f);
    } else if (f === 'LICENSE.md') {
      const src = readFileSync(full, 'utf8');
      const next = src.replace('`2017` `<Indieweb WordPress Outreach Club>`', '2017 Indieweb WordPress Outreach Club');
      if (next !== src) writeFileSync(full, next);
    }
  }
}
/** Build the expected tree for `sha` into `out` (created). Returns the plugin version header. */
export function extract({ source, ref, sha, out, url }) {
  const tmp = mkdtempSync(path.join(os.tmpdir(), 'indieauth-src-'));
  try {
    // read-tree + checkout-index, not git archive: the fork's .gitattributes export-ignores files we need (LICENSE.md).
    const env = { ...process.env, GIT_INDEX_FILE: path.join(tmp, '.index') };
    const tree = path.join(tmp, 'tree');
    mkdirSync(tree);
    execFileSync('git', ['-C', source, 'read-tree', sha], { env, stdio: ['ignore', 'pipe', 'pipe'] });
    execFileSync('git', ['-C', source, 'checkout-index', '-a', `--prefix=${tree}/`], { env, stdio: ['ignore', 'pipe', 'pipe'] });
    mkdirSync(out, { recursive: true });
    for (const name of ALLOWLIST) {
      const from = path.join(tree, name);
      if (!existsSync(from)) throw new Error(`${name} is missing in ${sha}`);
      cpSync(from, path.join(out, name), { recursive: true });
    }
    const main = readFileSync(path.join(out, 'indieauth.php'), 'utf8');
    const m = /^\s*\*\s*Version:\s*(\S+)\s*$/m.exec(main);
    if (!m) throw new Error('No "Version:" header in indieauth.php');
    applyPatches(out);
    writeFileSync(path.join(out, 'VERSION.txt'), versionText({ ref, sha, version: m[1], source: url || source }));
    return m[1];
  } finally {
    rmSync(tmp, { recursive: true, force: true });
  }
}
export function resolveSha(source, ref) {
  const sha = git(source, ['rev-parse', '--verify', `${ref}^{commit}`]).trim();
  if (!SHA_RE.test(sha)) throw new Error(`Cannot resolve ${ref} in ${source}`);
  return sha;
}
export function vendor({ root = REPO_ROOT, source, ref } = {}) {
  const pin = existsSync(path.join(root, PIN_FILE)) ? readPin(root) : {};
  const src = source || pin.source;
  const r = ref || pin.ref;
  if (!src || !r) throw new Error('source and ref are required (indieauth-pin.json or --source/--ref)');
  const sha = resolveSha(src, r);
  const dest = path.join(root, DEST_REL);
  const stage = mkdtempSync(path.join(os.tmpdir(), 'indieauth-out-'));
  try {
    extract({ source: src, ref: r, sha, out: stage, url: pin.url });
    rmSync(dest, { recursive: true, force: true });
    mkdirSync(path.dirname(dest), { recursive: true });
    cpSync(stage, dest, { recursive: true });
  } finally {
    rmSync(stage, { recursive: true, force: true });
  }
  writeFileSync(path.join(root, PIN_FILE), JSON.stringify({ source: src, ref: r, sha, ...(pin.url ? { url: pin.url } : {}) }, null, 2) + '\n');
  return { sha, ref: r, source: src };
}
/** Returns a list of differences between the checked-in copy and a fresh extract of the pinned SHA (empty = ok). */
export function check({ root = REPO_ROOT } = {}) {
  const pin = readPin(root);
  if (!SHA_RE.test(pin.sha || '')) throw new Error('indieauth-pin.json has no full sha');
  const dest = path.join(root, DEST_REL);
  if (!existsSync(dest)) return [`${DEST_REL} is missing`];
  const stage = mkdtempSync(path.join(os.tmpdir(), 'indieauth-chk-'));
  let clone = null;
  try {
    let source = pin.source;
    if (!source || !existsSync(source)) {
      if (!pin.url) throw new Error(`pin.source ${source} does not exist and the pin has no url`);
      source = path.join(stage, '..', path.basename(stage) + '-clone');
      execFileSync('git', ['clone', '--quiet', '--no-checkout', pin.url, source], { stdio: ['ignore', 'pipe', 'pipe'] });
      clone = source;
    }
    extract({ source, ref: pin.ref, sha: pin.sha, out: stage, url: pin.url });
    const want = new Set(walk(stage));
    const have = new Set(walk(dest));
    const diffs = [];
    for (const f of want) {
      if (!have.has(f)) diffs.push(`missing: ${f}`);
      else if (!readFileSync(path.join(stage, f)).equals(readFileSync(path.join(dest, f)))) diffs.push(`changed: ${f}`);
    }
    for (const f of have) if (!want.has(f)) diffs.push(`extra: ${f}`);
    return diffs;
  } finally {
    rmSync(stage, { recursive: true, force: true });
    if (clone) rmSync(clone, { recursive: true, force: true });
  }
}
export const ADAPTER_REL = `${PLUGIN_REL}/lib/mcp-adapter`;
/** Rewrites the text domain 'mcp-adapter' to the plugin's in every PHP file under `dir`. Returns the changed files. */
export function patchMcpAdapter(dir = path.join(REPO_ROOT, ADAPTER_REL)) {
  const changed = [];
  for (const f of walk(dir).filter((n) => n.endsWith('.php'))) {
    const full = path.join(dir, f);
    const src = readFileSync(full, 'utf8');
    const next = rewriteTextDomain(src, 'mcp-adapter');
    assertNoTextDomain(next, 'mcp-adapter', f);
    if (next !== src) {
      writeFileSync(full, next);
      changed.push(f);
    }
  }
  return changed;
}
/** Returns the files under `dir` that still have a gettext call with the 'mcp-adapter' text domain (empty = ok). */
export function checkMcpAdapter(dir = path.join(REPO_ROOT, ADAPTER_REL)) {
  return walk(dir)
    .filter((n) => n.endsWith('.php'))
    .filter((f) => {
      const src = readFileSync(path.join(dir, f), 'utf8');
      if (rewriteTextDomain(src, 'mcp-adapter') !== src) return true;
      try {
        assertNoTextDomain(src, 'mcp-adapter', f);
        return false;
      } catch {
        return true;
      }
    });
}
function arg(name) {
  const i = process.argv.indexOf(name);
  return i > -1 ? process.argv[i + 1] : undefined;
}
if (process.argv[1] === fileURLToPath(import.meta.url)) {
  try {
    if (process.argv.includes('--check-adapter')) {
      const bad = checkMcpAdapter();
      if (bad.length) {
        bad.forEach((f) => console.error(`ERROR: ${ADAPTER_REL}/${f} still has the 'mcp-adapter' text domain`));
        process.exit(1);
      }
      console.log(`OK: no 'mcp-adapter' text domain left in ${ADAPTER_REL}`);
    } else if (process.argv.includes('--adapter')) {
      const changed = patchMcpAdapter();
      console.log(`Rewrote the text domain in ${changed.length} file(s) of ${ADAPTER_REL}`);
    } else if (process.argv.includes('--check')) {
      const diffs = check();
      if (diffs.length) {
        diffs.forEach((d) => console.error(`ERROR: ${d}`));
        process.exit(1);
      }
      console.log(`OK: ${DEST_REL} matches ${readPin().sha}`);
    } else {
      const r = vendor({ source: arg('--source'), ref: arg('--ref') });
      console.log(`Vendored ${r.ref} (${r.sha}) into ${DEST_REL}`);
    }
  } catch (e) {
    console.error(`vendor-indieauth failed: ${e.message}`);
    process.exit(2);
  }
}
