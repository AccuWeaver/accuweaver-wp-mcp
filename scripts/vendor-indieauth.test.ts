import { execFileSync } from 'node:child_process';
import { mkdtempSync, mkdirSync, readFileSync, rmSync, writeFileSync, existsSync } from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { afterEach, describe, expect, it } from 'vitest';
// @ts-expect-error plain ESM script without types
import * as vi from './vendor-indieauth.mjs';
const MAIN = `<?php\n/**\n * Plugin Name: IndieAuth\n * Version: 5.1.0.2-accuweaver\n */\n`;
describe('vendor-indieauth', () => {
  const dirs: string[] = [];
  afterEach(() => dirs.splice(0).forEach((d) => rmSync(d, { recursive: true, force: true })));
  function tmp() {
    const d = mkdtempSync(path.join(os.tmpdir(), 'vi-'));
    dirs.push(d);
    return d;
  }
  function fixture() {
    const src = tmp();
    const root = tmp();
    const put = (f: string, c: string) => {
      mkdirSync(path.dirname(path.join(src, f)), { recursive: true });
      writeFileSync(path.join(src, f), c);
    };
    put('indieauth.php', MAIN);
    put('includes/a.php', '<?php\n');
    put('templates/t.php', '<?php\n');
    put('lib/mf2/Parser.php', '<?php\n');
    put('lib/mf2/LICENSE.md', 'CC0\n');
    put('js/x.js', '//\n');
    put('languages/x.pot', '#\n');
    put('LICENSE.md', 'MIT\n');
    put('vendor/autoload.php', '<?php\n');
    put('tests/t.php', '<?php\n');
    put('bin/b.sh', '#\n');
    put('composer.json', '{}\n');
    // Same as the real fork: LICENSE.md is export-ignored, so git archive would drop it.
    put('.gitattributes', 'LICENSE.md export-ignore\n');
    const git = (...a: string[]) => execFileSync('git', ['-C', src, '-c', 'user.name=t', '-c', 'user.email=t@t', ...a], { encoding: 'utf8' });
    git('init', '-q', '-b', 'main');
    git('add', '-A');
    git('commit', '-q', '-m', 'one');
    mkdirSync(path.join(root, 'accuweaver-mcp-auth'), { recursive: true });
    return { src, root, git };
  }
  it('copies the allowlist, skips vendor and tests, writes VERSION.txt and the pin', () => {
    const { src, root, git } = fixture();
    const sha = git('rev-parse', 'HEAD').trim();
    const r = vi.vendor({ root, source: src, ref: 'main' });
    expect(r.sha).toBe(sha);
    const dest = path.join(root, 'accuweaver-mcp-auth/lib/indieauth');
    for (const f of ['indieauth.php', 'LICENSE.md', 'includes/a.php', 'templates/t.php', 'lib/mf2/LICENSE.md', 'js/x.js', 'languages/x.pot', 'VERSION.txt']) {
      expect(existsSync(path.join(dest, f)), f).toBe(true);
    }
    for (const f of ['vendor', 'tests', 'bin', 'composer.json', '.gitattributes']) expect(existsSync(path.join(dest, f)), f).toBe(false);
    const version = readFileSync(path.join(dest, 'VERSION.txt'), 'utf8');
    expect(version).toContain('Ref:     main');
    expect(version).toContain(`SHA:     ${sha}`);
    expect(version).toContain('Version: 5.1.0.2-accuweaver');
    expect(version).toContain('License: MIT');
    expect(JSON.parse(readFileSync(path.join(root, 'indieauth-pin.json'), 'utf8'))).toEqual({ source: src, ref: 'main', sha });
  });
  it('replaces previous content and --check detects changes, extras and missing files', () => {
    const { src, root } = fixture();
    const dest = path.join(root, 'accuweaver-mcp-auth/lib/indieauth');
    mkdirSync(dest, { recursive: true });
    writeFileSync(path.join(dest, 'stale.php'), 'x');
    vi.vendor({ root, source: src, ref: 'main' });
    expect(existsSync(path.join(dest, 'stale.php'))).toBe(false);
    expect(vi.check({ root })).toEqual([]);
    writeFileSync(path.join(dest, 'includes/a.php'), '<?php // changed\n');
    expect(vi.check({ root })).toEqual(['changed: includes/a.php']);
    vi.vendor({ root });
    writeFileSync(path.join(dest, 'extra.php'), 'x');
    rmSync(path.join(dest, 'js'), { recursive: true });
    expect(vi.check({ root }).sort()).toEqual(['extra: extra.php', 'missing: js/x.js']);
  });
  it('--check uses the pinned SHA, not the moving ref', () => {
    const { src, root, git } = fixture();
    vi.vendor({ root, source: src, ref: 'main' });
    writeFileSync(path.join(src, 'includes/a.php'), '<?php // later\n');
    git('commit', '-qam', 'two');
    expect(vi.check({ root })).toEqual([]);
  });
});
