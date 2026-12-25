import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
const path = new URL('../powers-registry.json', import.meta.url);
const raw = readFileSync(path, 'utf8');
const reg = JSON.parse(raw);
describe('powers-registry.json', () => {
  it('describes the accuweaver-wp-sites power in this repository', () => {
    expect(reg.name).toBe('accuweaver');
    expect(reg.powers).toHaveLength(1);
    const p = reg.powers[0];
    expect(p.name).toBe('accuweaver-wp-sites');
    expect(p.repositoryCloneUrl).toBe('https://github.com/roboweaver/accuweaver-wp-mcp.git');
    expect(p.pathInRepo).toBe('powers/accuweaver-wp-sites');
    expect(p.repositoryBranch).toBe('main');
  });
  it('has a PNG icon of at most 256x256', () => {
    const m = /^data:image\/png;base64,(.+)$/.exec(reg.powers[0].iconUrl);
    expect(m).not.toBeNull();
    const png = Buffer.from(m![1], 'base64');
    expect(png.subarray(1, 4).toString()).toBe('PNG');
    expect(png.readUInt32BE(16)).toBeLessThanOrEqual(256);
    expect(png.readUInt32BE(20)).toBeLessThanOrEqual(256);
  });
  it('mentions no omnis name', () => {
    expect(raw.toLowerCase()).not.toContain('omnis');
  });
});
