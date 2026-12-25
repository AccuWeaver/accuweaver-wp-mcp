import { describe, expect, it } from 'vitest';
// @ts-expect-error plain JavaScript module
import * as s from '../powers/accuweaver-wp-sites/scripts/sites.mjs';

describe('endpointUrl', () => {
  it('adds the endpoint to a site root and keeps a subdirectory', () => {
    expect(s.endpointUrl('https://Example.com/')).toBe('https://example.com/wp-json/accuweaver-mcp/v1/mcp');
    expect(s.endpointUrl('https://example.com/blog')).toBe('https://example.com/blog/wp-json/accuweaver-mcp/v1/mcp');
    expect(s.endpointUrl('https://example.com/wp-json/accuweaver-mcp/v1/mcp')).toBe('https://example.com/wp-json/accuweaver-mcp/v1/mcp');
  });
  it('allows http only for loopback', () => {
    expect(s.endpointUrl('http://localhost:8089')).toBe('http://localhost:8089/wp-json/accuweaver-mcp/v1/mcp');
    expect(() => s.endpointUrl('http://example.com')).toThrow();
  });
  it.each([
    'https://user:pw@example.com', 'https://example.com/#x', 'https://example.com/?a=1', 'ftp://example.com',
    'https://example.com/a b', "https://example.com/'; rm -rf ~ #", '', 'not a url',
  ])('rejects %j', (u) => {
    expect(() => s.endpointUrl(u)).toThrow();
  });
});

describe('names and commands', () => {
  it('derives and checks names', () => {
    expect(s.deriveName('https://www.Dev.Example.com/wp-json/accuweaver-mcp/v1/mcp')).toBe('accuweaver-dev-example-com');
    expect(s.deriveName('http://localhost:8089/wp-json/accuweaver-mcp/v1/mcp')).toBe('accuweaver-localhost-8089');
    expect(() => s.checkName('Bad Name')).toThrow();
    expect(() => s.checkName("x';ls")).toThrow();
    expect(s.checkName('accuweaver-a')).toBe('accuweaver-a');
  });
  it('quotes shell values', () => {
    expect(s.shq("a'b")).toBe(`'a'\\''b'`);
    expect(s.cliAdd('n', 'https://e.com/wp-json/accuweaver-mcp/v1/mcp')).toBe("kiro-cli mcp add --name 'n' --url 'https://e.com/wp-json/accuweaver-mcp/v1/mcp' --scope global");
  });
  it('builds a URL-only entry that carries no oauth or port', () => {
    const url = 'https://e.com/wp-json/accuweaver-mcp/v1/mcp';
    const e = s.entryFor(url);
    expect(e).toEqual({ type: 'http', url });
    expect(s.cliAdd('n', url)).not.toMatch(/oauth|redirect/i);
  });
});

describe('list', () => {
  it('reads JSON with comments and filters AccuWeaver entries', () => {
    const cfg = s.parseJsonc(`{
      // note
      "mcpServers": {
        "a": { "type": "http", "url": "https://e.com/wp-json/accuweaver-mcp/v1/mcp", }, /* c */
        "b": { "url": "https://x.com/mcp//x", "disabled": true },
        "c": { "url": "https://f.com/wp-json/accuweaver-mcp/v1/mcp", "disabled": true, "headers": {"Authorization": "secret"} }
      }
    }`);
    expect(s.siteEntries(cfg)).toEqual([
      { name: 'a', url: 'https://e.com/wp-json/accuweaver-mcp/v1/mcp', disabled: false },
      { name: 'c', url: 'https://f.com/wp-json/accuweaver-mcp/v1/mcp', disabled: true },
    ]);
  });
});
describe('copilot client', () => {
  const url = 'https://e.com/wp-json/accuweaver-mcp/v1/mcp';
  it('prints copilot commands and a URL-only entry', () => {
    expect(s.copilotAdd('wpDev', url)).toBe(`copilot mcp add --transport http 'wpDev' '${url}'`);
    expect(s.copilotEntryFor(url)).toEqual({ type: 'http', url, tools: ['*'] });
    expect(s.main(['disable', 'wpDev', '--client', 'copilot'])).toBe("copilot mcp disable 'wpDev'");
    expect(s.main(['remove', 'wpDev', '--client', 'copilot'])).toBe("copilot mcp remove 'wpDev'");
    expect(() => s.main(['remove', "x';ls", '--client', 'copilot'])).toThrow();
  });
});
