# EduSoho H5 (h5微网校项目)

## 开发环境

### 1. 安装 Node/Yarn

使用 Volta 安装 Node / Yarn，当前项目使用的是 `Node 14.x` / `Yarn 1.x`。

### 2. 安装依赖

```bash
# 安装依赖 (需要锁定版本安装依赖，不然 yarn 新版本引入方式有更改，会导致报错)
yarn
```

### 3. 修改 API 接口地址

```bash
cp h5/build/env.js.example h5/build/env.js
```

根据实际情况修改。

### 4. 启动开发环境
```bash
# 开发阶段
npm run dev:h5
npm run dev:admin
```

