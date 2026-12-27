import fs from 'fs';
import path from 'path';
import { assert } from 'chai';

describe('no untrusted bootcss/bootcdn assets or demo html', function() {
  const rootDir = process.cwd();
  const forbiddenPattern = /(bootcss\.com|bootcdn\.)/i;

  function collectFiles(dirPath, results = []) {
    if (!fs.existsSync(dirPath)) {
      return results;
    }

    const entries = fs.readdirSync(dirPath, { withFileTypes: true });
    for (const entry of entries) {
      if (entry.name === 'node_modules' || entry.name === '.git') {
        continue;
      }
      const fullPath = path.join(dirPath, entry.name);
      if (entry.isDirectory()) {
        collectFiles(fullPath, results);
      } else if (/\.(js|vue|twig|html|php|css|less|scss|yml)$/i.test(entry.name)) {
        results.push(fullPath);
      }
    }
    return results;
  }

  it('removes web/static-dist/libs/codeages-design/dist/index.html', function() {
    const demoPath = path.join(rootDir, 'web/static-dist/libs/codeages-design/dist/index.html');
    assert.isFalse(fs.existsSync(demoPath));
  });

  it('excludes dist/index.html in webpack.config.js codeages-design copy ignore list', function() {
    const webpackConfig = require(path.join(rootDir, 'webpack.config.js'));
    const codeagesCopy = webpackConfig.onlyCopys.find(item => item.name === 'codeages-design');
    assert.isDefined(codeagesCopy);
    assert.include(codeagesCopy.ignore, 'dist/index.html');
  });

  [
    'app/Resources/static-src',
    'app/Resources/views',
    'web/static-dist',
    'h5/src',
    'vue3/src',
    'src'
  ].forEach(function(dir) {
    it(`contains zero bootcss/bootcdn references in ${dir}`, function() {
      const files = collectFiles(path.join(rootDir, dir));
      const hits = [];
      for (const file of files) {
        const content = fs.readFileSync(file, 'utf8');
        if (forbiddenPattern.test(content)) {
          hits.push(path.relative(rootDir, file));
        }
      }
      assert.deepEqual(hits, []);
    });
  });
});
