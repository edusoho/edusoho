const assert = require('assert');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync, spawnSync } = require('child_process');
const { JSDOM } = require('jsdom');
const { loadBuild, runBuild } = require('./production');

const rootDir = path.resolve(__dirname, '..');

function git(directory, args) {
  return execFileSync('git', args, { cwd: directory, encoding: 'utf8' });
}

function emittedFiles(stats) {
  return Object.keys(stats.compilation.assets);
}

function readAssets(output, names) {
  return new Map(names.map(name => [`/static-dist/${name}`, fs.readFileSync(path.join(output, name), 'utf8')]));
}

async function checkRuntime(entry, origin, cache, expectedVersion, expectedColor) {
  const dom = new JSDOM('<!doctype html><head></head><body><div class="agreement"></div></body>', {
    url: 'https://cdn.example.test/',
    runScripts: 'outside-only',
  });
  const { window } = dom;
  const requests = [];
  const append = window.document.head.appendChild.bind(window.document.head);

  window.document.head.appendChild = element => {
    const request = new URL(element.src || element.href).pathname;
    requests.push(request);
    // A cached URL always returns its old body, even after an origin upgrade.
    const body = cache.has(request) ? cache.get(request) : origin.get(request);
    assert.notStrictEqual(body, undefined, `Missing runtime resource: ${request}`);
    cache.set(request, body);
    append(element);

    if (element.tagName === 'SCRIPT') {
      window.eval(body);
    } else {
      const style = window.document.createElement('style');
      style.textContent = body;
      append(style);
    }
    setImmediate(() => element.onload && element.onload({ type: 'load', target: element }));
    return element;
  };

  try {
    window.eval(entry);
    const result = await window.loadAgreement();
    assert.strictEqual(result.default, expectedVersion);
    assert.strictEqual(window.getComputedStyle(window.document.querySelector('.agreement')).color, expectedColor);
    assert.strictEqual(requests.filter(name => name.endsWith('.js')).length, 1);
    assert.strictEqual(requests.filter(name => name.endsWith('.css')).length, 1);
    return requests;
  } finally {
    window.close();
  }
}

function checkPackageInputs(directory, entryName, oldAssets, newAssets) {
  const repository = path.join(directory, 'upgrade-repository');
  fs.mkdirSync(repository);
  fs.copyFileSync(path.join(rootDir, '.gitignore'), path.join(repository, '.gitignore'));
  git(repository, ['init', '--quiet']);

  const writeAsset = (name, body) => {
    const destination = path.join(repository, 'web/static-dist', name);
    fs.mkdirSync(path.dirname(destination), { recursive: true });
    fs.writeFileSync(destination, body);
  };
  oldAssets.forEach((body, url) => writeAsset(url.replace('/static-dist/', ''), body));
  writeAsset(entryName, 'old entry');
  // Legacy, unhashed resources must remain available during the transition.
  writeAsset('app/vue/dist/PurchaseAgreementSettings.js', 'legacy chunk');
  git(repository, ['add', '-A']);
  git(repository, ['-c', 'user.name=Build Test', '-c', 'user.email=build@example.test',
    '-c', 'commit.gpgsign=false', 'commit', '--quiet', '-m', 'previous release']);

  newAssets.forEach((body, url) => writeAsset(url.replace('/static-dist/', ''), body));
  writeAsset(entryName, 'new entry');
  git(repository, ['add', '-A']);
  const diff = git(repository, ['diff', '--cached', '--name-status']);
  assert(diff.includes(`M\tweb/static-dist/${entryName}`));
  for (const url of newAssets.keys()) {
    if (!oldAssets.has(url)) {
      assert(diff.includes(`A\tweb${url}`), `Upgrade diff omits ${url}`);
    }
  }
  assert(!/^D\t/m.test(diff), 'Upgrade must retain old chunks');
}

async function checkPipeline(pipeline) {
  const directory = fs.mkdtempSync(path.join(os.tmpdir(), `edusoho-chunks-${pipeline}-`));
  try {
    const { webpack, configs } = loadBuild(pipeline);
    const namespaces = configs.map(config => config.output.chunkFilename);
    assert.strictEqual(new Set(namespaces).size, configs.length, 'Compilers must use separate chunk directories');
    const cssPlugins = configs.map(config => config.plugins.find(plugin => plugin.constructor.name === 'MiniCssExtractPlugin'));
    assert.strictEqual(new Set(cssPlugins).size, configs.length, 'Compilers must not share CSS plugin instances');
    for (const config of configs) {
      assert.strictEqual(config.output.filename, '[name].js');
      assert.strictEqual(config.plugins.find(plugin => plugin.constructor.name === 'MiniCssExtractPlugin').options.filename, '[name].css');
    }

    const original = pipeline === 'pc' ? configs.find(config => config.name === 'app') : configs[0];
    const projectDir = process.cwd();
    const output = path.join(directory, 'output');
    const input = path.join(directory, 'input');
    fs.mkdirSync(input);
    const entryName = pipeline === 'pc' ? 'app/vue/views/system/purchase_agreement/index' : 'vue3/js/cache-test/index';
    fs.writeFileSync(path.join(input, 'entry.js'),
      'import "./initial.css"; window.loadAgreement = () => import(/* webpackChunkName: "agreement" */ "./agreement.js");');
    fs.writeFileSync(path.join(input, 'initial.css'), 'body { margin: 0; }');

    // Reuse the actual engine's output, optimization, CSS loaders and plugin.
    // Exclude JS transforms and copying unrelated production assets.
    const fixture = Object.assign({}, original, {
      context: input,
      entry: { [entryName]: path.join(input, 'entry.js') },
      output: Object.assign({}, original.output, { path: output }),
      module: { rules: original.module.rules.filter(rule => rule.test && rule.test.test('fixture.css')) },
      resolveLoader: { modules: [path.join(projectDir, 'node_modules'), path.join(rootDir, 'node_modules')] },
      plugins: original.plugins.filter(plugin => plugin.constructor.name === 'MiniCssExtractPlugin'),
    });
    const writeVersion = (version, color) => {
      fs.writeFileSync(path.join(input, 'agreement.js'), `import './agreement.css'; export default '${version}';`);
      fs.writeFileSync(path.join(input, 'agreement.css'), `.agreement { color: ${color}; }`);
    };
    const build = async () => {
      const stats = await runBuild(webpack, fixture);
      const files = emittedFiles(stats);
      const chunks = files.filter(name => name.startsWith('chunks/'));
      assert.strictEqual(chunks.length, 2, 'Expected one dynamic JS and one dynamic CSS asset');
      chunks.forEach(name => assert(/\.[a-f0-9]{12}\.(js|css)$/.test(name), `Unhashed chunk: ${name}`));
      assert(files.includes(`${entryName}.js`));
      assert(files.includes(`${entryName}.css`));
      return { chunks, assets: readAssets(output, chunks), entry: fs.readFileSync(path.join(output, `${entryName}.js`), 'utf8') };
    };

    writeVersion('26.4.1', 'red');
    const previous = await build();
    const repeat = await build();
    assert.deepStrictEqual(repeat.chunks.sort(), previous.chunks.sort(), 'Identical inputs must keep identical hashes');
    const cache = new Map();
    const previousRequests = await checkRuntime(previous.entry, previous.assets, cache, '26.4.1', 'red');

    writeVersion('26.4.2', 'blue');
    const current = await build();
    assert(current.chunks.every(name => !previous.chunks.includes(name)), 'Changed JS and CSS must both receive new URLs');
    previous.chunks.forEach(name => assert(fs.existsSync(path.join(output, name)), `Build removed old chunk: ${name}`));
    const currentRequests = await checkRuntime(current.entry, current.assets, cache, '26.4.2', 'blue');
    assert(currentRequests.every(name => !previousRequests.includes(name)), 'New runtime must avoid old CDN cache keys');
    checkPackageInputs(directory, `${entryName}.js`, previous.assets, current.assets);

    fs.writeFileSync(path.join(input, 'entry.js'), 'import "./does-not-exist.js";');
    await assert.rejects(runBuild(webpack, fixture), /Module not found|Can't resolve/);
    console.log(`${pipeline}: JS/CSS hashes, runtime cache isolation, upgrade inputs and build failures passed`);
  } finally {
    fs.rmSync(directory, { recursive: true, force: true });
  }
}

async function main() {
  const pipeline = process.argv[2];
  if (pipeline) {
    await checkPipeline(pipeline);
    return;
  }

  for (const target of ['pc', 'vue3']) {
    const result = spawnSync(process.execPath, [__filename, target, '--parameters', path.join(rootDir, 'webpack.config.js')], {
      cwd: rootDir,
      env: Object.assign({}, process.env, { NODE_ENV: 'production' }),
      encoding: 'utf8',
      timeout: 120000,
    });
    assert.strictEqual(result.status, 0, `${target} verification failed:\n${result.stdout}\n${result.stderr}`);
    console.log(result.stdout.trim());
  }

  const invalid = spawnSync(process.execPath, [path.join(__dirname, 'production.js'), '--pipeline', 'invalid'], {
    cwd: rootDir,
    env: Object.assign({}, process.env, { NODE_ENV: 'production' }),
    encoding: 'utf8',
  });
  assert.strictEqual(invalid.status, 1, 'Production CLI must fail on configuration errors');
}

main().catch(error => {
  console.error(error.stack || error);
  process.exitCode = 1;
});
