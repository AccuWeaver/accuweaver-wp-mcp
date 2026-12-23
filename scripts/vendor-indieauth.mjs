#!/usr/bin/env node
// Usage: node scripts/vendor-indieauth.mjs [--source <git repo>] [--ref <ref>] [--check]
// Copies the allowlisted files of the AccuWeaver IndieAuth fork at a pinned commit into
// accuweaver-mcp-auth/lib/indieauth/ and writes VERSION.txt. The pin lives in indieauth-pin.json
// ({ source, ref, sha }). Without --check the ref (default: the pin's ref) is resolved to a SHA and the pin is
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
export function versionText({ ref, sha, version, source }) {
  return (
    `Ref:     ${ref}\nSHA:     ${sha}\nVersion: ${version}\nSource:  ${source}\n` +
    `License: MIT (see LICENSE.md)\n`
  );
}
/** Build the expected tree for `sha` into `out` (created). Returns the plugin version header. */
export function extract({ source, ref, sha, out }) {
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
    writeFileSync(path.join(out, 'VERSION.txt'), versionText({ ref, sha, version: m[1], source }));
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
    extract({ source: src, ref: r, sha, out: stage });
    rmSync(dest, { recursive: true, force: true });
    mkdirSync(path.dirname(dest), { recursive: true });
    cpSync(stage, dest, { recursive: true });
  } finally {
    rmSync(stage, { recursive: true, force: true });
  }
  writeFileSync(path.join(root, PIN_FILE), JSON.stringify({ source: src, ref: r, sha }, null, 2) + '\n');
  return { sha, ref: r, source: src };
}
/** Returns a list of differences between the checked-in copy and a fresh extract of the pinned SHA (empty = ok). */
export function check({ root = REPO_ROOT } = {}) {
  const pin = readPin(root);
  if (!SHA_RE.test(pin.sha || '')) throw new Error('indieauth-pin.json has no full sha');
  const dest = path.join(root, DEST_REL);
  if (!existsSync(dest)) return [`${DEST_REL} is missing`];
  const stage = mkdtempSync(path.join(os.tmpdir(), 'indieauth-chk-'));
  try {
    extract({ source: pin.source, ref: pin.ref, sha: pin.sha, out: stage });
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
  }
}
function arg(name) {
  const i = process.argv.indexOf(name);
  return i > -1 ? process.argv[i + 1] : undefined;
}
if (process.argv[1] === fileURLToPath(import.meta.url)) {
  try {
    if (process.argv.includes('--check')) {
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
