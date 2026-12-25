import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

const path = new URL('../powers-registry.json', import.meta.url);
const raw = readFileSync(path, 'utf8');
const reg = JSON.parse(raw);

// Kiro reads ~/.kiro/powers/registries/<id>.json; the only valid types are "local" (inline powers) and "repo".
describe('powers-registry.json (Kiro local-type registry)', () => {
  it('is a local registry named accuweaver with one inline power', () => {
    expect(reg.name).toBe('accuweaver');
    expect(reg.type).toBe('local');
    expect(reg.powers).toHaveLength(1);
  });
  it('lists accuweaver-wp-sites with a GitHub repo source', () => {
    const p = reg.powers[0];
    expect(p.name).toMatch(/^[a-z0-9-]+$/);
    expect(p.name).toBe('accuweaver-wp-sites');
    expect(typeof p.description).toBe('string');
    expect(p.autoInstall).toBe(false);
    expect(p.repositoryUrl).toBe('https://github.com/AccuWeaver/accuweaver-wp-mcp');
    expect(p.source).toEqual({
      type: 'repo',
      repositoryCloneUrl: 'https://github.com/AccuWeaver/accuweaver-wp-mcp.git',
      pathInRepo: 'powers/accuweaver-wp-sites',
      repositoryBranch: 'main',
    });
    expect(p.repositoryCloneUrl).toBeUndefined();
  });
  it('has a PNG icon of at most 128x128 and under 40 KB encoded', () => {
    const m = /^data:image\/png;base64,(.+)$/.exec(reg.powers[0].iconUrl);
    expect(m).not.toBeNull();
    const png = Buffer.from(m![1], 'base64');
    expect(m![1].length).toBeLessThan(40_000);
    expect(png.subarray(1, 4).toString()).toBe('PNG');
    expect(png.readUInt32BE(16)).toBeLessThanOrEqual(128);
    expect(png.readUInt32BE(20)).toBeLessThanOrEqual(128);
  });
  it('mentions no omnis name', () => {
    expect(raw.toLowerCase()).not.toContain('omnis');
  });
});
