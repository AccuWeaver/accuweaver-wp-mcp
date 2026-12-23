#!/usr/bin/env node
// Pinned bundle manifest tools. bundle.json (repo root) is the source of truth.
//   node scripts/bundle.mjs sync            write accuweaver-mcp-auth/bundle-data.php from bundle.json
//   node scripts/bundle.mjs check           validate bundle.json and fail if bundle-data.php is out of date
//   node scripts/bundle.mjs verify          download each asset, compare sha256 (network)
//   node scripts/bundle.mjs mirror <dir>    verify, then write the IndieAuth zip and <asset>.sha256 files into <dir>
//   node scripts/bundle.mjs notes <version> render the release notes from .github/release-notes.tpl.md
import { createHash } from 'node:crypto';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { REPO_ROOT } from './plugin-version.mjs';

const KEYS = ['mcpServer', 'indieAuthFork'];
const DATA_REL = 'accuweaver-mcp-auth/bundle-data.php';
const GITHUB_URL = /^https:\/\/github\.com\/roboweaver\/[A-Za-z0-9._-]+\/releases\/(tag|download)\/[^\s'"\\]+$/;

export function loadManifest(root = REPO_ROOT) {
  const m = JSON.parse(readFileSync(path.join(root, 'bundle.json'), 'utf8'));
  for (const k of KEYS) {
    const e = m[k];
    if (!e) throw new Error(`bundle.json: missing ${k}`);
    for (const f of ['version', 'releaseUrl', 'assetUrl', 'sha256']) {
      if (typeof e[f] !== 'string' || !e[f]) throw new Error(`bundle.json: ${k}.${f} missing`);
    }
    if (!/^[0-9a-f]{64}$/.test(e.sha256)) throw new Error(`bundle.json: ${k}.sha256 is not a sha256 hex digest`);
    for (const f of ['releaseUrl', 'assetUrl']) {
      if (!GITHUB_URL.test(e[f])) throw new Error(`bundle.json: ${k}.${f} must be a roboweaver GitHub release URL`);
    }
    if (!/^[0-9A-Za-z.+-]+$/.test(e.version)) throw new Error(`bundle.json: ${k}.version has odd characters`);
  }
  return m;
}

export function assetName(entry) {
  return decodeURIComponent(new URL(entry.assetUrl).pathname.split('/').pop());
}

const phpStr = (s) => `'${String(s).replace(/\\/g, '\\\\').replace(/'/g, "\\'")}'`;

export function renderPhp(m) {
  const block = (k, key) =>
    `\t'${key}' => array(\n` +
    ['version', 'releaseUrl', 'assetUrl', 'sha256']
      .map((f) => `\t\t'${f}' => ${phpStr(m[k][f])},`)
      .join('\n') +
    `\n\t\t'file' => ${phpStr(assetName(m[k]))},\n\t),\n`;
  return (
    `<?php\n// Generated from bundle.json by scripts/bundle.mjs. Do not edit.\ndefined( 'ABSPATH' ) || exit;\n\nreturn array(\n` +
    block('mcpServer', 'mcp_server') +
    block('indieAuthFork', 'indieauth_fork') +
    `);\n`
  );
}

export function renderNotes(template, m, changelog, version, tag) {
  const rel = (k) => `https://github.com/roboweaver/accuweaver-mcp-auth/releases/download/${tag}/${assetName(m[k])}`;
  const vars = {
    VERSION: version,
    TAG: tag,
    PLUGIN_ZIP_URL: `https://github.com/roboweaver/accuweaver-mcp-auth/releases/download/${tag}/accuweaver-mcp-auth-${version}.zip`,
    MCP_VERSION: m.mcpServer.version,
    MCP_URL: m.mcpServer.assetUrl,
    MCP_SOURCE_URL: m.mcpServer.releaseUrl,
    MCP_SHA256: m.mcpServer.sha256,
    FORK_VERSION: m.indieAuthFork.version,
    FORK_URL: rel('indieAuthFork'),
    FORK_SOURCE_URL: m.indieAuthFork.releaseUrl,
    FORK_SHA256: m.indieAuthFork.sha256,
    CHANGELOG: changelog.trim(),
  };
  return template.replace(/\{\{([A-Z0-9_]+)\}\}/g, (_, k) => {
    if (!(k in vars)) throw new Error(`Unknown template variable ${k}`);
    return vars[k];
  });
}

async function download(entry) {
  const res = await fetch(entry.assetUrl, { redirect: 'follow' });
  if (!res.ok) throw new Error(`${entry.assetUrl}: HTTP ${res.status}`);
  const buf = Buffer.from(await res.arrayBuffer());
  const sha = createHash('sha256').update(buf).digest('hex');
  if (sha !== entry.sha256) throw new Error(`${entry.assetUrl}: sha256 ${sha} does not match manifest ${entry.sha256}`);
  return buf;
}

async function main() {
  const [cmd, arg, arg2] = process.argv.slice(2);
  const m = loadManifest();
  const dataFile = path.join(REPO_ROOT, DATA_REL);
  if (cmd === 'sync') {
    writeFileSync(dataFile, renderPhp(m));
    console.log(`Wrote ${DATA_REL}`);
  } else if (cmd === 'check') {
    if (readFileSync(dataFile, 'utf8') !== renderPhp(m)) {
      throw new Error(`${DATA_REL} is out of date. Run: node scripts/bundle.mjs sync`);
    }
    console.log('OK: bundle.json is valid and bundle-data.php is in sync.');
  } else if (cmd === 'verify' || cmd === 'mirror') {
    if (cmd === 'mirror') mkdirSync(arg, { recursive: true });
    // The MCP server runs from its original release with npx, so only the IndieAuth zip is mirrored.
    for (const k of KEYS) {
      const buf = await download(m[k]);
      console.log(`OK ${assetName(m[k])} sha256 ${m[k].sha256}`);
      if (cmd === 'mirror' && k === 'indieAuthFork') {
        writeFileSync(path.join(arg, assetName(m[k])), buf);
        writeFileSync(path.join(arg, `${assetName(m[k])}.sha256`), `${m[k].sha256}  ${assetName(m[k])}\n`);
      }
    }
  } else if (cmd === 'notes') {
    if (!/^\d+\.\d+\.\d+$/.test(arg || '')) throw new Error('Usage: bundle.mjs notes <X.Y.Z> <changelog-file>');
    const tpl = readFileSync(path.join(REPO_ROOT, '.github/release-notes.tpl.md'), 'utf8');
    process.stdout.write(renderNotes(tpl, m, readFileSync(arg2, 'utf8'), arg, `v${arg}`));
  } else {
    throw new Error('Usage: bundle.mjs sync|check|verify|mirror <dir>|notes <X.Y.Z> <changelog-file>');
  }
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  main().catch((e) => {
    console.error(e.message);
    process.exit(1);
  });
}
