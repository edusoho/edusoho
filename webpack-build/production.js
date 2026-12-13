const fs = require('fs');
const path = require('path');
const { createRequire } = require('module');

const rootDir = path.resolve(__dirname, '..');
const engines = {
  pc: 'es-webpack-engine',
  vue3: '@codeages/webpack-vue3',
};

function configureChunks(configs, pipeline) {
  return configs.map((config, index) => {
    const name = String(config.name || index).replace(/[^a-zA-Z0-9_-]/g, '_');
    const directory = `chunks/${pipeline}/${name}`;

    return Object.assign({}, config, {
      output: Object.assign({}, config.output, {
        chunkFilename: `${directory}/[id].[contenthash:12].js`,
      }),
      plugins: config.plugins.map(plugin => {
        if (plugin.constructor.name !== 'MiniCssExtractPlugin') {
          return plugin;
        }

        // The engine shares plugin instances between compilers. Each compiler
        // needs its own CSS plugin so its runtime uses the correct directory.
        return new plugin.constructor(Object.assign({}, plugin.options, {
          chunkFilename: `${directory}/[id].[contenthash:12].css`,
        }));
      }),
    });
  });
}

function loadBuild(pipeline) {
  if (!Object.prototype.hasOwnProperty.call(engines, pipeline)) {
    throw new Error(`Unknown build pipeline: ${pipeline}`);
  }

  const projectDir = pipeline === 'vue3' ? path.join(rootDir, 'vue3') : rootDir;
  process.chdir(projectDir);

  const projectRequire = createRequire(path.join(projectDir, 'package.json'));
  const engineRequire = createRequire(projectRequire.resolve(`${engines[pipeline]}/package.json`));
  const configs = engineRequire('./dist/webpack.base').default;

  return {
    webpack: engineRequire('webpack'),
    configs: configureChunks(configs, pipeline),
  };
}

function runBuild(webpack, configs) {
  return new Promise((resolve, reject) => {
    let compiler;
    compiler = webpack(configs, (error, stats) => {
      const finish = closeError => {
        if (error || closeError) {
          reject(error || closeError);
        } else if (stats.hasErrors()) {
          reject(new Error(stats.toString({ all: false, errors: true, children: true })));
        } else {
          resolve(stats);
        }
      };

      if (compiler && typeof compiler.close === 'function') {
        compiler.close(finish);
      } else {
        finish();
      }
    });
  });
}

// 页面模板按逻辑路径引用共享 chunk（app/js/common.js、app/js/common.css），
// 而 webpack 会把共享 chunk 输出到 chunks/<pipeline>/<name>/[id].[contenthash].js。
// 构建后按产物 manifest 镜像回逻辑路径，否则页面加载不到共享 chunk，
// 入口 bundle 的延迟模块会一直等待 chunk 0，导致入口代码（如 window.cd）不执行。
const MIRRORED_CHUNKS = ['app/js/common.js', 'app/js/common.css'];

function mirrorSharedChunks(distDir) {
  const manifestFile = path.join(distDir, 'app/chunk-manifest.json');

  if (!fs.existsSync(manifestFile)) {
    return;
  }

  const manifest = JSON.parse(fs.readFileSync(manifestFile, 'utf8'));

  MIRRORED_CHUNKS.forEach(logicalPath => {
    const emittedPath = manifest[logicalPath];

    if (!emittedPath || emittedPath === logicalPath) {
      return;
    }

    const source = path.join(distDir, emittedPath);

    if (!fs.existsSync(source)) {
      return;
    }

    fs.copyFileSync(source, path.join(distDir, logicalPath));
  });
}

async function main() {
  try {
    const pipelineIndex = process.argv.indexOf('--pipeline');
    const pipeline = pipelineIndex === -1 ? 'pc' : process.argv[pipelineIndex + 1];
    const { webpack, configs } = loadBuild(pipeline);
    const stats = await runBuild(webpack, configs);

    if (pipeline === 'pc') {
      mirrorSharedChunks(path.join(rootDir, 'web/static-dist'));
    }

    console.log(stats.toString({ colors: Boolean(process.stdout.isTTY), modules: false }));
  } catch (error) {
    console.error(error.stack || error);
    process.exitCode = 1;
  }
}

module.exports = { configureChunks, loadBuild, runBuild };

if (require.main === module) {
  main();
}
