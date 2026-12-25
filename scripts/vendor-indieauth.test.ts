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
    mkdirSync(path.join(root, 'accuweaver-wp-mcp'), { recursive: true });
    return { src, root, git };
  }
  it('copies the allowlist, skips vendor and tests, writes VERSION.txt and the pin', () => {
    const { src, root, git } = fixture();
    const sha = git('rev-parse', 'HEAD').trim();
    const r = vi.vendor({ root, source: src, ref: 'main' });
    expect(r.sha).toBe(sha);
    const dest = path.join(root, 'accuweaver-wp-mcp/lib/indieauth');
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
    const dest = path.join(root, 'accuweaver-wp-mcp/lib/indieauth');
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
  const G = "if ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}";
  const phpOk = () => {
    try {
      execFileSync('php', ['-v'], { stdio: 'ignore' });
      return true;
    } catch {
      return false;
    }
  };
  const lint = (code: string) => {
    const f = path.join(tmp(), 't.php');
    writeFileSync(f, code);
    execFileSync('php', ['-l', f], { stdio: 'pipe' });
  };
  describe('addAbspathGuard', () => {
    const cases: Record<string, string> = {
      'no namespace': '<?php\necho 1;\n',
      namespaced: '<?php\nnamespace A\\B;\n\nuse C\\D;\nuse E\\F;\n\nclass X {}\n',
      declare: '<?php\ndeclare(strict_types=1);\n\nclass X {}\n',
      'declare and namespace': '<?php\ndeclare(strict_types=1);\nnamespace A;\nuse B\\C;\nclass X {}\n',
      'braced namespace': '<?php\nnamespace IndieAuth {\n\tclass X {}\n}\n',
      'commented namespace': '<?php\nnamespace IndieAuth; // the main namespace\nuse B\\C;\nclass X {}\n',
    };
    for (const [name, code] of Object.entries(cases)) {
      it(`guards after the first statements: ${name}`, () => {
        const out = vi.addAbspathGuard(code);
        expect(out).toContain(G);
        expect(vi.addAbspathGuard(out)).toBe(out);
        if (name !== 'no namespace') expect(out.indexOf(G)).toBeGreaterThan(out.search(/namespace|declare/));
        if (phpOk()) lint(out);
      });
    }
    it('puts the guard after use statements of a namespace', () => {
      expect(vi.addAbspathGuard(cases.namespaced)).toBe(`<?php\nnamespace A\\B;\n\nuse C\\D;\nuse E\\F;\n${G}\n\nclass X {}\n`);
    });
    it('throws when there is no safe insertion point', () => {
      expect(() => vi.addAbspathGuard('<?php\ndeclare(\n\tstrict_types=1\n);\nclass X {}\n')).toThrow(/declare/);
      expect(() => vi.addAbspathGuard('<?php\nnamespace A\\B\n;\nclass X {}\n')).toThrow(/namespace/);
      expect(() => vi.addAbspathGuard('<?php echo 1;\n')).toThrow(/opening/);
    });
    it('wraps a file that does not start with <?php', () => {
      expect(vi.addAbspathGuard('html')).toBe(`<?php\n${G}\n?>\nhtml`);
    });
  });
  describe('rewriteTextDomain', () => {
    it('rewrites single and multi-line calls and leaves other domains alone', () => {
      const src = "<?php\n__( 'a', 'indieauth' );\nesc_html_e(\n\t'b %s',\n\t\"indieauth\"\n);\n_n( 'x', 'y', $n, 'indieauth' );\n__( 'c', 'other' );\n$o->__( 'd', 'indieauth' );\n";
      expect(vi.rewriteTextDomain(src)).toBe(
        "<?php\n__( 'a', 'accuweaver-wp-mcp' );\nesc_html_e(\n\t'b %s',\n\t'accuweaver-wp-mcp'\n);\n_n( 'x', 'y', $n, 'accuweaver-wp-mcp' );\n__( 'c', 'other' );\n$o->__( 'd', 'indieauth' );\n",
      );
    });
    it('is not thrown off by apostrophes in comments inside a multi-line call', () => {
      const src = "<?php\n__(\n\t'It works', // don't break on this\n\t'indieauth' # nor on it's this\n);\n__( /* can't */ 'z', 'indieauth' );\n";
      const out = vi.rewriteTextDomain(src);
      expect(out).not.toContain("'indieauth'");
      expect(out.match(/'accuweaver-wp-mcp'/g)).toHaveLength(2);
    });
    it('rewrites another domain on request (mcp-adapter)', () => {
      expect(vi.rewriteTextDomain("<?php __( 'a', 'mcp-adapter' );", 'mcp-adapter')).toBe("<?php __( 'a', 'accuweaver-wp-mcp' );");
    });
    it('assertNoTextDomain throws on a leftover and ignores comments', () => {
      expect(() => vi.assertNoTextDomain("<?php __( 'a', 'indieauth' );", 'indieauth', 'f.php')).toThrow(/f\.php.*indieauth/);
      expect(() => vi.assertNoTextDomain("<?php // __( 'a', 'indieauth' );\n__( 'a', 'accuweaver-wp-mcp' );", 'indieauth')).not.toThrow();
    });
  });
  describe('patches during vendor()', () => {
    const MF2 = `<?php\nnamespace Mf2;\n\n/**\n * Fetch microformats2\n *\n * @return array\n */\nfunction fetch($url) {\n\t$ch = curl_init($url);\n\treturn curl_exec($ch);\n}\n\nfunction host($u) {\n\treturn parse_url($u, PHP_URL_HOST);\n}\n`;
    it('patches mf2 (no cURL, wp_parse_url) and fails when cURL code remains', () => {
      const out = vi.patchMf2(MF2);
      expect(out).not.toMatch(/curl_/);
      expect(out).toContain('\\wp_parse_url($u');
      expect(() => vi.patchMf2('<?php\nfunction other() { return curl_init(); }\n')).toThrow(/cURL/);
    });
    it('applies the guard, text domain, mf2 patch and LICENSE placeholders to the vendored tree', () => {
      const { src, root, git } = fixture();
      writeFileSync(path.join(src, 'includes/a.php'), "<?php\nnamespace IndieAuth;\n__( 'x', 'indieauth' );\n");
      writeFileSync(path.join(src, 'lib/mf2/Parser.php'), MF2);
      writeFileSync(path.join(src, 'LICENSE.md'), 'Copyright (c) `2017` `<Indieweb WordPress Outreach Club>`\n');
      writeFileSync(path.join(src, 'indieauth.php'), MAIN.replace(' */\n', ' * Text Domain: indieauth\n */\n'));
      git('add', '-A');
      git('commit', '-q', '-m', 'two');
      vi.vendor({ root, source: src, ref: 'main' });
      const dest = path.join(root, 'accuweaver-wp-mcp/lib/indieauth');
      const a = readFileSync(path.join(dest, 'includes/a.php'), 'utf8');
      expect(a).toContain(G);
      expect(a).toContain("'accuweaver-wp-mcp'");
      expect(readFileSync(path.join(dest, 'lib/mf2/Parser.php'), 'utf8')).not.toMatch(/curl_/);
      expect(readFileSync(path.join(dest, 'LICENSE.md'), 'utf8')).toBe('Copyright (c) 2017 Indieweb WordPress Outreach Club\n');
      expect(readFileSync(path.join(dest, 'indieauth.php'), 'utf8')).toContain('Text Domain: accuweaver-wp-mcp');
      expect(vi.check({ root })).toEqual([]);
    });
    it('fails the vendor run when a patched file does not parse', () => {
      if (!phpOk()) return;
      const { src, root, git } = fixture();
      writeFileSync(path.join(src, 'includes/a.php'), '<?php\nclass {\n');
      git('add', '-A');
      git('commit', '-q', '-m', 'bad');
      expect(() => vi.vendor({ root, source: src, ref: 'main' })).toThrow(/php -l failed/);
    });
  });
  describe('pin url', () => {
    it('keeps url in the pin and writes it to VERSION.txt instead of the local source', () => {
      const { src, root } = fixture();
      writeFileSync(path.join(root, 'indieauth-pin.json'), JSON.stringify({ source: src, ref: 'main', url: 'https://example.org/fork' }));
      const r = vi.vendor({ root });
      expect(JSON.parse(readFileSync(path.join(root, 'indieauth-pin.json'), 'utf8'))).toEqual({ source: src, ref: 'main', sha: r.sha, url: 'https://example.org/fork' });
      const version = readFileSync(path.join(root, 'accuweaver-wp-mcp/lib/indieauth/VERSION.txt'), 'utf8');
      expect(version).toContain('Source:  https://example.org/fork');
      expect(version).not.toContain(src);
    });
    it('check() clones pin.url when pin.source does not exist', () => {
      const { src, root } = fixture();
      vi.vendor({ root, source: src, ref: 'main' });
      const pin = JSON.parse(readFileSync(path.join(root, 'indieauth-pin.json'), 'utf8'));
      writeFileSync(path.join(root, 'indieauth-pin.json'), JSON.stringify({ ...pin, source: '/nonexistent/fork', url: src }));
      // VERSION.txt records the url, so pin the checked-in copy to the same url first.
      vi.vendor({ root, source: src, ref: 'main' });
      writeFileSync(path.join(root, 'indieauth-pin.json'), JSON.stringify({ ...JSON.parse(readFileSync(path.join(root, 'indieauth-pin.json'), 'utf8')), source: '/nonexistent/fork' }));
      expect(vi.check({ root })).toEqual([]);
      writeFileSync(path.join(root, 'accuweaver-wp-mcp/lib/indieauth/includes/a.php'), '<?php // changed\n');
      expect(vi.check({ root })).toEqual(['changed: includes/a.php']);
    });
    it('check() throws when the source is missing and there is no url', () => {
      const { src, root } = fixture();
      vi.vendor({ root, source: src, ref: 'main' });
      const pin = JSON.parse(readFileSync(path.join(root, 'indieauth-pin.json'), 'utf8'));
      writeFileSync(path.join(root, 'indieauth-pin.json'), JSON.stringify({ ...pin, source: '/nonexistent/fork' }));
      expect(() => vi.check({ root })).toThrow(/no url/);
    });
  });
  describe('mcp-adapter text domain', () => {
    it('patchMcpAdapter rewrites the domain and checkMcpAdapter reports leftovers', () => {
      const dir = tmp();
      mkdirSync(path.join(dir, 'inc'));
      writeFileSync(path.join(dir, 'a.php'), "<?php\n__( 'a', 'mcp-adapter' );\n");
      writeFileSync(path.join(dir, 'inc/b.php'), "<?php\nesc_html__(\n\t'b', // isn't\n\t'mcp-adapter'\n);\n__( 'c', 'accuweaver-wp-mcp' );\n");
      expect(vi.checkMcpAdapter(dir).sort()).toEqual(['a.php', 'inc/b.php']);
      expect(vi.patchMcpAdapter(dir).sort()).toEqual(['a.php', 'inc/b.php']);
      expect(vi.checkMcpAdapter(dir)).toEqual([]);
      expect(readFileSync(path.join(dir, 'a.php'), 'utf8')).toBe("<?php\n__( 'a', 'accuweaver-wp-mcp' );\n");
      expect(vi.patchMcpAdapter(dir)).toEqual([]);
    });
    it('the committed lib/mcp-adapter has no mcp-adapter text domain left', () => {
      expect(vi.checkMcpAdapter()).toEqual([]);
    });
  });
});
