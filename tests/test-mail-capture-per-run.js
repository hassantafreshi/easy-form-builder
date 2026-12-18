/**
 * QA round 9, B4 (test tooling): two runs of test-conditional-scopes-e2e-browser.js (two worktrees, two sites) shared
 * one mail-capture folder (qa/efb-mail-capture). The second run found the folder, installed no capture of its own
 * (wp-env.js captureMail does nothing for a folder that exists), and each run's clearMail() wiped the other's mails:
 * 3 mail checks failed. Now an automated run has its own folder (named like its own webhook log), and the capture
 * mu-plugin is named after its folder, so removing one run's capture leaves another's in place.
 * No WordPress needed: a temporary folder stands in for the site. Run: node tests/test-mail-capture-per-run.js
 */
'use strict';
const fs = require('fs');
const os = require('os');
const path = require('path');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };

const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'efb-mailcap-'));
const site = path.join(tmp, 'site');
fs.mkdirSync(path.join(site, 'wp-content'), { recursive: true });
fs.writeFileSync(path.join(site, 'wp-load.php'), '<?php // stand-in');
process.env.EFB_WP_ROOT = site;
const W = require('./wp-env');
const mu = path.join(site, 'wp-content', 'mu-plugins');
const muFiles = () => { try { return fs.readdirSync(mu).filter((f) => /mail-capture/.test(f)).sort(); } catch (e) { return []; } };

const a = path.join(tmp, 'efb-mail-capture-scopes-1');
const b = path.join(tmp, 'efb-mail-capture-scopes-2');
const stopA = W.captureMail(a);
const stopB = W.captureMail(b);
t('two runs with their own folders each install a capture (two mu-plugins)', muFiles().length === 2 && fs.existsSync(a) && fs.existsSync(b), muFiles());
const bFile = muFiles().find((f) => fs.readFileSync(path.join(mu, f), 'utf8').indexOf(JSON.stringify(b)) !== -1);
stopA();
t("removing the first run's capture leaves the second's in place", muFiles().length === 1 && muFiles()[0] === bFile && fs.existsSync(b) && !fs.existsSync(a), muFiles());
stopB();
t('…and the second run removes its own', muFiles().length === 0 && !fs.existsSync(b), muFiles());
// A folder that already exists (the owner's own capture) is still left alone.
const own = path.join(tmp, 'owner-capture');
fs.mkdirSync(own);
W.captureMail(own)();
t('a folder that already exists is the site\'s own capture: nothing installed, nothing removed', muFiles().length === 0 && fs.existsSync(own));

// The scopes browser test: an automated run's mail folder carries the run's own name, as its webhook log does.
const src = fs.readFileSync(path.join(__dirname, 'test-conditional-scopes-e2e-browser.js'), 'utf8');
const line = (src.match(/^const MAIL_DIR\s*=.*$/m) || [''])[0];
t('test-conditional-scopes-e2e-browser.js: MAIL_DIR is per run (named with HOOK_NAME), shared only for a page prepared by hand', /HOOK_NAME/.test(line) && src.indexOf('const HOOK_NAME') < src.indexOf('const MAIL_DIR'), line);

fs.rmSync(tmp, { recursive: true, force: true });
console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
