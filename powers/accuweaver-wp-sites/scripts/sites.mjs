#!/usr/bin/env node
// Helper for the manage-sites skills. It validates site URLs, builds the Kiro or GitHub Copilot entry and the
// kiro-cli or copilot commands (--client kiro, the default, or --client copilot), and lists the AccuWeaver entries
// from the user mcp.json (Kiro) or mcp-config.json (Copilot). It never writes any file and never runs another program.
import { readFileSync } from 'node:fs';
import { homedir } from 'node:os';
import { dirname, join } from 'node:path';
import { pathToFileURL } from 'node:url';

export const MCP_PATH = '/wp-json/accuweaver-mcp/v1/mcp';
const NAME_RE = /^[a-z0-9][a-z0-9-]{0,62}$/;
const COPILOT_NAME_RE = /^[A-Za-z0-9][A-Za-z0-9_-]{0,62}$/;
const LOOPBACK = new Set(['localhost', '127.0.0.1', '[::1]']);

/** Validate a site URL (site root or full endpoint) and return the endpoint URL. Throws Error with a plain message. */
export function endpointUrl(input) {
  if (typeof input !== 'string' || input.trim() === '' || /[\s\u0000-\u001f\u007f]/.test(input.trim())) {
    throw new Error('The URL is empty or contains whitespace or control characters.');
  }
  let u;
  try {
    u = new URL(input.trim());
  } catch {
    throw new Error('The URL is not valid.');
  }
  const loopback = LOOPBACK.has(u.hostname);
  if (u.protocol !== 'https:' && !(u.protocol === 'http:' && loopback)) {
    throw new Error('The URL must use https (http is allowed only for localhost or 127.0.0.1).');
  }
  if (u.username !== '' || u.password !== '') throw new Error('The URL must not contain a user name or password.');
  if (u.hash !== '' || input.includes('#')) throw new Error('The URL must not contain a fragment (#).');
  if (u.search !== '' || input.includes('?')) throw new Error('The URL must not contain a query string (?).');
  if (u.hostname === '') throw new Error('The URL has no host.');
  let path = u.pathname.replace(/\/+$/, '');
  if (path.endsWith(MCP_PATH)) path = path.slice(0, -MCP_PATH.length);
  if (!/^(\/[A-Za-z0-9._~%-]+)*$/.test(path) || path.split('/').includes('..')) {
    throw new Error('The URL path contains characters that are not allowed.');
  }
  return `${u.protocol}//${u.host}${path}${MCP_PATH}`;
}

/** Derive a server name like accuweaver-example-com (or accuweaver-localhost-8089) from an endpoint URL. */
export function deriveName(endpoint) {
  const u = new URL(endpoint);
  let host = u.hostname.replace(/^\[|\]$/g, '').replace(/^www\./, '');
  if (u.port) host += `-${u.port}`;
  let label = host.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
  label = `accuweaver-${label}`.slice(0, 63).replace(/-+$/, '');
  return label;
}

/** Validate a server name chosen by the user. */
export function checkName(name, client = 'kiro') {
  if (client === 'copilot') {
    if (typeof name !== 'string' || !COPILOT_NAME_RE.test(name)) {
      throw new Error('The name must be 1 to 63 characters: letters, digits, hyphens and underscores, starting with a letter or digit.');
    }
    return name;
  }
  if (typeof name !== 'string' || !NAME_RE.test(name)) {
    throw new Error('The name must be 1 to 63 characters: lowercase letters, digits and hyphens, starting with a letter or digit.');
  }
  return name;
}

export function entryFor(endpoint, disabled = false) {
  return disabled ? { type: 'http', url: endpoint, disabled: true } : { type: 'http', url: endpoint };
}

/** Quote one value for a POSIX shell with single quotes. */
export function shq(value) {
  return `'${String(value).replace(/'/g, `'\\''`)}'`;
}

export function cliAdd(name, endpoint, { disabled = false, force = false } = {}) {
  return `kiro-cli mcp add --name ${shq(name)} --url ${shq(endpoint)} --scope global${disabled ? ' --disabled' : ''}${force ? ' --force' : ''}`;
}

/** GitHub Copilot entry for ~/.copilot/mcp-config.json: URL only, all tools. */
export function copilotEntryFor(endpoint) {
  return { type: 'http', url: endpoint, tools: ['*'] };
}
export function copilotAdd(name, endpoint) {
  return `copilot mcp add --transport http ${shq(name)} ${shq(endpoint)}`;
}
export function copilotRemove(name) {
  return `copilot mcp remove ${shq(name)}`;
}
export function copilotToggle(name, enable) {
  return `copilot mcp ${enable ? 'enable' : 'disable'} ${shq(name)}`;
}
export function cliRemove(name) {
  return `kiro-cli mcp remove --name ${shq(name)} --scope global`;
}

/** Strip comments and trailing commas from JSON with comments, leaving string contents alone. */
export function parseJsonc(text) {
  let out = '';
  let inStr = false;
  for (let i = 0; i < text.length; i++) {
    const c = text[i];
    if (inStr) {
      out += c;
      if (c === '\\') out += text[++i] ?? '';
      else if (c === '"') inStr = false;
    } else if (c === '"') {
      inStr = true;
      out += c;
    } else if (c === '/' && text[i + 1] === '/') {
      while (i < text.length && text[i] !== '\n') i++;
      out += '\n';
    } else if (c === '/' && text[i + 1] === '*') {
      i += 2;
      while (i < text.length && !(text[i] === '*' && text[i + 1] === '/')) i++;
      i++;
    } else {
      out += c;
    }
  }
  return JSON.parse(out.replace(/,(\s*[}\]])/g, '$1'));
}

/** Return the AccuWeaver site entries ({name, url, disabled}) from parsed mcp.json content. */
export function siteEntries(config) {
  const servers = config && typeof config === 'object' && config.mcpServers && typeof config.mcpServers === 'object' ? config.mcpServers : {};
  const rows = [];
  for (const [name, s] of Object.entries(servers)) {
    if (s && typeof s === 'object' && typeof s.url === 'string' && s.url.endsWith(MCP_PATH)) {
      rows.push({ name, url: s.url, disabled: s.disabled === true });
    }
  }
  return rows;
}

function copilotHome() {
  return process.env.COPILOT_HOME || join(homedir(), '.copilot');
}
function userConfigPath(client = 'kiro') {
  return client === 'copilot' ? join(copilotHome(), 'mcp-config.json') : join(homedir(), '.kiro', 'settings', 'mcp.json');
}
/** Names listed in disabledMcpServers of the Copilot settings.json (read only); empty when absent or unreadable. */
function copilotDisabled(file) {
  try {
    const d = parseJsonc(readFileSync(join(dirname(file), 'settings.json'), 'utf8')).disabledMcpServers;
    return Array.isArray(d) ? d : [];
  } catch {
    return [];
  }
}

const USAGE = `Usage: node sites.mjs <command> [options]
  add <url> [--name <name>] [--json]   validate the URL; print the entry, kiro-cli command and snippet
  remove <name>                        print the kiro-cli command to remove an entry
  disable <url> --name <name>          print the command and snippet that re-add an entry with "disabled": true
  enable <url> --name <name>           print the command and snippet that re-add an entry enabled
  list [--file <path>] [--json]        list AccuWeaver entries from the user mcp.json (read only)
Add --client copilot to any command for GitHub Copilot (~/.copilot/mcp-config.json, or $COPILOT_HOME):
  add prints the copilot command and snippet; remove <name>, enable <name>, disable <name> print the copilot command.
This script never writes a file and never runs a command.`;

function parseArgs(argv) {
  const pos = [];
  const opt = {};
  for (let i = 0; i < argv.length; i++) {
    const a = argv[i];
    if (a === '--json') opt.json = true;
    else if (a === '--name' || a === '--file' || a === '--client') {
      if (i + 1 >= argv.length) throw new Error(`${a} needs a value.`);
      opt[a.slice(2)] = argv[++i];
    } else if (a.startsWith('--')) throw new Error(`Unknown option ${a}.`);
    else pos.push(a);
  }
  return { pos, opt };
}

function buildCopilot(pos, opt) {
  if (pos.length !== 1) throw new Error('Give exactly one site URL.');
  const endpoint = endpointUrl(pos[0]);
  const name = opt.name !== undefined ? checkName(opt.name, 'copilot') : deriveName(endpoint);
  const entry = copilotEntryFor(endpoint);
  return { name, url: endpoint, entry, cliCommand: copilotAdd(name, endpoint), snippet: JSON.stringify({ mcpServers: { [name]: entry } }, null, 2) };
}
function build(cmd, pos, opt) {
  if (pos.length !== 1) throw new Error('Give exactly one site URL.');
  const endpoint = endpointUrl(pos[0]);
  const name = opt.name !== undefined ? checkName(opt.name) : deriveName(endpoint);
  const disabled = cmd === 'disable';
  const entry = entryFor(endpoint, disabled);
  return {
    name,
    url: endpoint,
    entry,
    cliCommand: cliAdd(name, endpoint, { disabled, force: cmd !== 'add' }),
    snippet: JSON.stringify({ mcpServers: { [name]: entry } }, null, 2),
  };
}

function mainCopilot(cmd, pos, opt) {
  if (cmd === 'add') {
    const r = buildCopilot(pos, opt);
    if (opt.json) return JSON.stringify(r, null, 2);
    return [
      `Name: ${r.name}`,
      `URL:  ${r.url}`,
      '', 'Command (needs GitHub Copilot CLI installed; run it in a terminal or approve it in Copilot):', r.cliCommand,
      '', 'Or paste into ~/.copilot/mcp-config.json under "mcpServers":', r.snippet,
    ].join('\n');
  }
  if (cmd === 'remove' || cmd === 'enable' || cmd === 'disable') {
    if (pos.length !== 1) throw new Error('Give exactly one entry name.');
    const name = checkName(pos[0], 'copilot');
    return cmd === 'remove' ? copilotRemove(name) : copilotToggle(name, cmd === 'enable');
  }
  if (cmd === 'list') {
    const file = opt.file ?? userConfigPath('copilot');
    let rows;
    try {
      rows = siteEntries(parseJsonc(readFileSync(file, 'utf8')));
    } catch (e) {
      if (e.code === 'ENOENT') rows = [];
      else throw new Error(`Could not read ${file}: ${e.message}`);
    }
    const off = copilotDisabled(file);
    rows = rows.map((r) => ({ ...r, disabled: r.disabled || off.includes(r.name) }));
    if (opt.json) return JSON.stringify(rows, null, 2);
    if (rows.length === 0) return 'No AccuWeaver site entries found.';
    return rows.map((r) => `${r.name}\t${r.disabled ? 'disabled' : 'enabled'}\t${r.url}`).join('\n');
  }
  throw new Error(`Unknown command ${cmd}.\n${USAGE}`);
}
export function main(argv) {
  const [cmd, ...rest] = argv;
  if (!cmd || cmd === '--help' || cmd === '-h') return USAGE;
  const { pos, opt } = parseArgs(rest);
  const client = opt.client ?? 'kiro';
  if (client !== 'kiro' && client !== 'copilot') throw new Error('--client must be kiro or copilot.');
  if (client === 'copilot') return mainCopilot(cmd, pos, opt);
  if (cmd === 'add' || cmd === 'enable' || cmd === 'disable') {
    if ((cmd !== 'add') && opt.name === undefined) throw new Error('--name is required.');
    const r = build(cmd, pos, opt);
    if (opt.json) return JSON.stringify(r, null, 2);
    return [
      `Name: ${r.name}`,
      `URL:  ${r.url}`,
      '', 'Command (needs Kiro CLI installed and signed in with kiro-cli login; run it in a terminal or approve it in Kiro):', r.cliCommand,
      '', `${cmd === 'add' ? 'Or paste' : 'Alternative, paste'} into "Kiro: Open user MCP config (JSON)" under "mcpServers":`, r.snippet,
    ].join('\n');
  }
  if (cmd === 'remove') {
    if (pos.length !== 1) throw new Error('Give exactly one entry name.');
    return cliRemove(checkName(pos[0]));
  }
  if (cmd === 'list') {
    const file = opt.file ?? userConfigPath();
    let rows;
    try {
      rows = siteEntries(parseJsonc(readFileSync(file, 'utf8')));
    } catch (e) {
      if (e.code === 'ENOENT') rows = [];
      else throw new Error(`Could not read ${file}: ${e.message}`);
    }
    if (opt.json) return JSON.stringify(rows, null, 2);
    if (rows.length === 0) return 'No AccuWeaver site entries found.';
    return rows.map((r) => `${r.name}\t${r.disabled ? 'disabled' : 'enabled'}\t${r.url}`).join('\n');
  }
  throw new Error(`Unknown command ${cmd}.\n${USAGE}`);
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  try {
    console.log(main(process.argv.slice(2)));
  } catch (e) {
    console.error(`Error: ${e.message}`);
    process.exit(1);
  }
}
