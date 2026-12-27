<p align="center">
  <img src="app/Resources/static-src/app/img/bottom_logo.png" alt="EduSoho" width="180">
</p>

<h1 align="center">EduSoho 网络课堂</h1>

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-EduSoho%201.1%20%2B%20NO%20CLAUDE-red?style=flat-square" alt="EduSoho 授权协议 V1.1（NO CLAUDE）"></a>
</p>

<p align="center">
  <a href="https://www.edusoho.com/">官网</a> ·
  <a href="https://demo.edusoho.com/">在线演示</a> ·
  <a href="https://github.com/edusoho/edusoho/releases/latest">下载安装包</a> ·
  <a href="docs/installation.md">安装文档</a> ·
  <a href="https://developer.edusoho.com/">开发指南</a>
</p>

EduSoho 网络课堂是由杭州阔知网络科技有限公司开发、支持私有化部署的在线教学平台。教育机构可用它搭建独立网校，企业可用它开展内部培训。教师可以组织课程、班级和考试，学员可以按任务学习，管理员可以查看学习进度和运营数据。

## 主要功能

- **课程教学**　创建课程，按章节和任务编排图文、音视频和直播课时。
- **班级与学员管理**　组织班级教学，管理教师和学员，跟踪学习进度。
- **题库与考核**　管理题库和试卷，布置作业、练习和考试，查看答卷并批阅。
- **网校运营**　管理课程商品、订单和优惠码，查看学员与学习数据。
- **多端学习**　支持 PC 网校和 H5 微网校，学员可通过电脑或手机访问课程。

## 快速开始

1. 从 [GitHub Releases](https://github.com/edusoho/edusoho/releases/latest) 下载 `edusoho-*.tar.gz` 安装包并解压。
2. 按[安装与升级指南](docs/installation.md)配置 PHP 和 MySQL，初始化站点和管理员账号。
3. 将 Web 服务器的站点根目录指向项目的 `web/`，访问站点域名并登录后台。

云视频转码、云直播和短信等功能需要配置相应服务。各版本的变更见 [CHANGELOG](CHANGELOG)。

## 开发与贡献

开发环境配置、前端构建、主题与插件扩展见 [EduSoho 开发指南](https://developer.edusoho.com/)。

欢迎通过 [GitHub Issues](https://github.com/edusoho/edusoho/issues) 反馈缺陷或提出建议，也可以通过 [Pull Requests](https://github.com/edusoho/edusoho/pulls) 提交改进。反馈缺陷时，请附上 EduSoho 版本、运行环境和复现步骤。安全问题请通过[官网联系方式](https://www.edusoho.com/)私下报告。

## 授权协议

使用、修改和分发请遵守 [EduSoho 授权协议 V1.1](LICENSE)。**商业使用须取得商业授权。** 随包的第三方组件按各自许可证使用。

**No Claude**　根据第二章第 7 条，Anthropic 及其关联方未获授权，不得为自身利益抓取代码、训练、微调、蒸馏或评测模型。独立开发者为自己的项目工作时，仍可在原有授权范围内选择 Claude、Claude Code 等工具。Anthropic 不因此获得留存或复用代码的权利。

此前已取得的授权按原约定执行。查看[历史协议 V1.0](https://github.com/edusoho/edusoho/wiki/EduSoho%E5%BC%80%E6%BA%90%E5%8D%8F%E8%AE%AEV1.0%E7%89%88%E6%9C%AC)。
