# 管理数据 API

管理数据 API 面向第三方系统的数据同步场景，提供学员、学习记录、考试成绩、订单、课程目录和课程资料元数据的只读查询能力。

这些接口使用独立的 `/api/admin_data/*` 路径，不改变已有 App API 的路径、参数和响应结构，可避免影响使用旧版接口的客户端。

> **版本提示**
>
> 请求必须携带 `Accept: application/vnd.edusoho.v2+json`。未携带该请求头时，请求会进入旧版 API，无法访问本文档中的接口。

## 接口一览

| 数据 | 请求地址 | 用途 |
| --- | --- | --- |
| 学员数据 | `GET /api/admin_data/users` | 查询学员账号和资料字段 |
| 课程学习汇总 | `GET /api/admin_data/course_learning_records` | 查询学员在课程计划中的整体学习进度 |
| 任务学习明细 | `GET /api/admin_data/course_task_learning_records` | 查询课程下全部学员的任务学习记录 |
| 考试成绩 | `GET /api/admin_data/exam_results` | 查询考试成绩、考试次数和批阅状态 |
| 订单数据 | `GET /api/admin_data/orders` | 查询后台订单及订单明细 |
| 课程目录 | `GET /api/admin_data/course_contents` | 查询章节、课时和任务目录元数据 |
| 课程资料元数据 | `GET /api/admin_data/course_materials` | 查询课程资料及文件唯一标识 |

## 调用前准备

调用接口前，需要由超级管理员完成以下配置：

1. 进入后台的“系统 → 系统管理 → API 设置”。
2. 开启 API 设置开关。
3. 将调用方服务器的出口 IP 加入外部应用 IP 白名单。
4. 获取后台生成的 `AppKey` 和 `SecretKey`。
5. 确保鉴权后对应的系统用户具有 `ROLE_SUPER_ADMIN` 权限。

> **安全提示**
>
> `SecretKey` 只能保存在服务端，不应写入网页、移动端或公开代码仓库。密钥泄露后应立即在后台重置。

## 认证与请求头

### 使用 API 设置密钥

根据 `AppKey` 和 `SecretKey` 生成访问令牌：

```text
Access-Token = MD5(AppKey + "-" + SecretKey)
```

Shell 示例：

```bash
BASE_URL="https://school.example.com"
APP_KEY="your-app-key"
SECRET_KEY="your-secret-key"
ACCESS_TOKEN="$(printf '%s' "${APP_KEY}-${SECRET_KEY}" | md5sum | awk '{print $1}')"

curl --get "${BASE_URL}/api/admin_data/users" \
  --header "Accept: application/vnd.edusoho.v2+json" \
  --header "Access-Token: ${ACCESS_TOKEN}" \
  --data-urlencode "limit=10"
```

macOS 可将生成令牌的命令替换为：

```bash
ACCESS_TOKEN="$(printf '%s' "${APP_KEY}-${SECRET_KEY}" | md5)"
```

### 使用超级管理员令牌

已有超级管理员登录令牌的系统，也可以使用 `X-Auth-Token`：

```http
Accept: application/vnd.edusoho.v2+json
X-Auth-Token: your-super-admin-token
```

### 公共请求头

| 请求头 | 必填 | 说明 |
| --- | --- | --- |
| `Accept` | 是 | 固定为 `application/vnd.edusoho.v2+json` |
| `Access-Token` | 二选一 | API 设置密钥计算得到的访问令牌 |
| `X-Auth-Token` | 二选一 | 超级管理员登录令牌 |

## 公共约定

### 权限与方法

- 所有接口只允许超级管理员访问。
- 所有接口只支持 `GET`，不会修改业务数据。
- 每次成功调用都会写入系统日志，日志模块和操作分别为 `admin_data`、`read`。

### 分页

所有接口均支持以下分页参数：

| 参数 | 类型 | 必填 | 默认值 | 说明 |
| --- | --- | --- | --- | --- |
| `offset` | integer | 否 | `0` | 从第几条记录开始返回 |
| `limit` | integer | 否 | `10` | 每次最多返回多少条，最大值为 `100` |

分页响应统一使用 `data` 和 `paging`：

```json
{
  "data": [],
  "paging": {
    "total": 0,
    "offset": 0,
    "limit": 10
  }
}
```

### 时间格式

- 时间查询参数支持 Unix 时间戳或可解析的日期时间，例如 `1788192000`、`2026-09-01 00:00:00`。
- 响应中的时间使用 ISO 8601 格式，例如 `2026-09-01T08:30:00+08:00`。
- 无时间值时返回 `null`。

### 金额格式

订单金额使用系统内部最小货币单位。人民币场景下单位为“分”，例如 `payAmount: 1990` 表示人民币 19.90 元。

### 错误响应

```json
{
  "error": {
    "message": "错误描述信息",
    "code": 9
  }
}
```

| HTTP 状态码 | 场景 |
| --- | --- |
| `400` | 缺少必填参数、参数格式错误或请求了不允许返回的字段 |
| `401` | 未提供有效身份认证 |
| `403` | 当前身份不是超级管理员，或 API 密钥、IP 白名单校验未通过 |
| `404` | 接口或请求的数据集不存在 |
| `405` | 使用了 `GET` 以外的请求方法，API 错误码为 `12` |
| `500` | 服务内部错误 |

## 学员数据

查询系统中的学员账号。接口内部固定使用学员身份条件，不返回仅为教师或管理员的账号。

```http
GET /api/admin_data/users
```

### 查询参数

| 参数 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| `fields` | string | 否 | 逗号分隔的响应字段；未传时返回默认字段 |
| `locked` | boolean | 否 | 按账号锁定状态筛选 |
| `destroyed` | boolean | 否 | 按账号注销状态筛选 |
| `nickname` | string | 否 | 按用户名筛选 |
| `verifiedMobile` | string | 否 | 按认证手机号筛选 |
| `email` | string | 否 | 按邮箱筛选 |
| `id_GT` | integer | 否 | 返回 ID 大于该值的学员，适合增量同步 |
| `createdTimeStart` | datetime | 否 | 注册时间下限 |
| `createdTimeEnd` | datetime | 否 | 注册时间上限 |
| `updatedTimeStart` | datetime | 否 | 更新时间下限 |
| `offset` | integer | 否 | 分页偏移量 |
| `limit` | integer | 否 | 每页数量，最大 `100` |

### 可选响应字段

`fields` 支持以下字段：

| 字段 | 类型 | 默认返回 | 说明 |
| --- | --- | --- | --- |
| `id` | integer | 是 | 学员 ID |
| `uuid` | string | 是 | 学员 UUID |
| `nickname` | string | 是 | 用户名 |
| `truename` | string | 是 | 真实姓名 |
| `verifiedMobile` | string | 是 | 认证手机号 |
| `email` | string | 是 | 邮箱 |
| `createdTime` | datetime | 是 | 注册时间 |
| `updatedTime` | datetime | 是 | 更新时间 |
| `registeredWay` | string | 是 | 注册来源 |
| `locked` | boolean | 是 | 是否锁定 |
| `destroyed` | boolean | 是 | 是否注销 |
| `roles` | array | 否 | 用户角色 |
| `type` | string | 否 | 用户类型 |
| `gender` | string | 否 | 性别 |
| `company` | string | 否 | 公司 |
| `job` | string | 否 | 职位 |
| `school` | string | 否 | 学校 |
| `class` | string | 否 | 班级 |

请求示例：

```bash
curl --get "${BASE_URL}/api/admin_data/users" \
  --header "Accept: application/vnd.edusoho.v2+json" \
  --header "Access-Token: ${ACCESS_TOKEN}" \
  --data-urlencode "fields=id,nickname,truename,verifiedMobile,createdTime" \
  --data-urlencode "id_GT=18000" \
  --data-urlencode "limit=100"
```

响应示例：

```json
{
  "data": [
    {
      "id": 18733,
      "nickname": "student_001",
      "truename": "测试学员",
      "verifiedMobile": "13800000000",
      "createdTime": "2026-06-10T17:30:00+08:00"
    }
  ],
  "paging": {
    "total": 1,
    "offset": 0,
    "limit": 100
  }
}
```

## 课程学习汇总

按课程成员返回学员在课程计划中的整体学习情况。学习时长、必修任务完成数和完成率复用后台“学员学习统计”导出的统计口径。

```http
GET /api/admin_data/course_learning_records
```

### 查询参数

| 参数 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| `courseId` | integer | 否 | 课程计划 ID |
| `courseSetId` | integer | 否 | 课程 ID |
| `userId` | integer | 否 | 学员 ID |
| `createdTimeStart` | datetime | 否 | 加入课程时间下限 |
| `createdTimeEnd` | datetime | 否 | 加入课程时间上限 |
| `updatedTimeStart` | datetime | 否 | 学习记录更新时间下限 |
| `offset` | integer | 否 | 分页偏移量 |
| `limit` | integer | 否 | 每页数量，最大 `100` |

### 响应字段

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| `memberId` | integer | 课程成员记录 ID |
| `user` | object | 学员摘要，包含 `id`、`nickname`、`truename` |
| `courseSet` | object | 课程摘要，包含 `id`、`title` |
| `course` | object | 课程计划摘要，包含 `id`、`title` |
| `learnTimeMinutes` | integer | 累计学习时长，单位为分钟 |
| `compulsoryTaskNum` | integer | 必修任务总数 |
| `finishedCompulsoryTaskNum` | integer | 已完成必修任务数 |
| `compulsoryTaskFinishRate` | integer | 必修任务完成率，取值 `0` 至 `100` |
| `taskNum` | integer | 全部任务数 |
| `finishedTaskNum` | integer | 已完成任务数 |
| `lastLearnTime` | datetime | 最近学习时间 |
| `finishedTime` | datetime | 课程完成时间 |
| `isFinished` | boolean | 是否已完成课程 |
| `joinedTime` | datetime | 加入课程时间 |
| `updatedTime` | datetime | 学习记录更新时间 |

请求示例：

```bash
curl --get "${BASE_URL}/api/admin_data/course_learning_records" \
  --header "Accept: application/vnd.edusoho.v2+json" \
  --header "Access-Token: ${ACCESS_TOKEN}" \
  --data-urlencode "courseId=1400" \
  --data-urlencode "limit=100"
```

响应示例：

```json
{
  "data": [
    {
      "memberId": 3201,
      "user": {"id": 18733, "nickname": "student_001", "truename": "测试学员"},
      "courseSet": {"id": 1323, "title": "作业批阅"},
      "course": {"id": 1400, "title": "默认计划"},
      "learnTimeMinutes": 12,
      "compulsoryTaskNum": 3,
      "finishedCompulsoryTaskNum": 2,
      "compulsoryTaskFinishRate": 66,
      "taskNum": 3,
      "finishedTaskNum": 2,
      "lastLearnTime": "2026-08-20T09:20:00+08:00",
      "finishedTime": null,
      "isFinished": false,
      "joinedTime": "2026-08-19T10:00:00+08:00",
      "updatedTime": "2026-08-20T09:20:00+08:00"
    }
  ],
  "paging": {"total": 3, "offset": 0, "limit": 100}
}
```

## 任务学习明细

查询课程下全部学员的任务学习记录，不受当前登录学员身份限制。

```http
GET /api/admin_data/course_task_learning_records
```

### 查询参数

| 参数 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| `courseId` | integer | 否 | 课程计划 ID |
| `userId` | integer | 否 | 学员 ID |
| `courseTaskId` | integer | 否 | 任务 ID |
| `status` | string | 否 | 学习状态，例如 `start`、`finish` |
| `createdTimeStart` | datetime | 否 | 记录创建时间下限 |
| `createdTimeEnd` | datetime | 否 | 记录创建时间上限 |
| `finishedTimeStart` | datetime | 否 | 完成时间下限 |
| `finishedTimeEnd` | datetime | 否 | 完成时间上限 |
| `offset` | integer | 否 | 分页偏移量 |
| `limit` | integer | 否 | 每页数量，最大 `100` |

### 响应字段

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| `taskResultId` | integer | 任务学习记录 ID |
| `user` | object | 学员摘要，包含 `id`、`nickname`、`truename` |
| `courseId` | integer | 课程计划 ID |
| `taskId` | integer | 任务 ID |
| `taskTitle` | string | 任务名称 |
| `taskType` | string | 任务类型，例如 `video`、`testpaper`、`homework` |
| `isOptional` | boolean | 是否为选修任务 |
| `status` | string | 学习状态 |
| `learnTimeSeconds` | integer | 学习时长，单位为秒 |
| `watchTimeSeconds` | integer | 音视频观看时长，单位为秒 |
| `createdTime` | datetime | 记录创建时间 |
| `lastLearnTime` | datetime | 最近学习时间 |
| `finishedTime` | datetime | 完成时间 |
| `updatedTime` | datetime | 更新时间 |

请求示例：

```bash
curl --get "${BASE_URL}/api/admin_data/course_task_learning_records" \
  --header "Accept: application/vnd.edusoho.v2+json" \
  --header "Access-Token: ${ACCESS_TOKEN}" \
  --data-urlencode "courseId=1400" \
  --data-urlencode "status=finish" \
  --data-urlencode "limit=100"
```

响应示例：

```json
{
  "data": [
    {
      "taskResultId": 5101,
      "user": {"id": 18733, "nickname": "student_001", "truename": "测试学员"},
      "courseId": 1400,
      "taskId": 7873,
      "taskTitle": "考试批阅",
      "taskType": "testpaper",
      "isOptional": false,
      "status": "finish",
      "learnTimeSeconds": 180,
      "watchTimeSeconds": 0,
      "createdTime": "2026-08-20T09:00:00+08:00",
      "lastLearnTime": "2026-08-20T09:03:00+08:00",
      "finishedTime": "2026-08-20T09:03:00+08:00",
      "updatedTime": "2026-08-20T09:03:00+08:00"
    }
  ],
  "paging": {"total": 1, "offset": 0, "limit": 100}
}
```

## 考试成绩

查询课程考试任务产生的答题和批阅结果。接口返回成绩汇总，不返回题目、答案和解析。

```http
GET /api/admin_data/exam_results
```

### 查询参数

| 参数 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| `courseId` | integer | 条件必填 | 课程计划 ID；与 `taskId` 至少提供一个 |
| `taskId` | integer | 条件必填 | 考试任务 ID；与 `courseId` 至少提供一个 |
| `userId` | integer | 否 | 学员 ID |
| `status` | string | 否 | 答题状态，例如 `doing`、`reviewing`、`finished` |
| `beginTimeStart` | datetime | 否 | 开始答题时间下限 |
| `endTimeEnd` | datetime | 否 | 交卷时间上限 |
| `offset` | integer | 否 | 分页偏移量 |
| `limit` | integer | 否 | 每页数量，最大 `100` |

> `taskId` 必须对应考试类型的任务。传入其他任务类型时，接口返回空数据。

### 响应字段

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| `answerRecordId` | integer | 答题记录 ID |
| `user` | object | 学员摘要，包含 `id`、`nickname`、`truename` |
| `courseId` | integer | 课程计划 ID |
| `taskId` | integer | 考试任务 ID |
| `examTitle` | string | 考试名称 |
| `status` | string | 当前答题或批阅状态 |
| `score` | number | 当前答题记录成绩 |
| `firstScore` | number | 该学员本场考试的首次成绩 |
| `highestScore` | number | 该学员本场考试的最高成绩 |
| `latestScore` | number | 该学员本场考试的最近成绩 |
| `passedStatus` | string | 成绩等级；无等级时为 `none` |
| `isPassed` | boolean | 是否通过 |
| `attemptCount` | integer | 该学员本场考试的作答次数 |
| `usedTimeSeconds` | integer | 本次考试用时，单位为秒 |
| `beginTime` | datetime | 开始答题时间 |
| `endTime` | datetime | 交卷时间 |
| `reviewUserId` | integer | 批阅人 ID；未批阅时为 `0` |
| `reviewTime` | datetime | 批阅时间 |

请求示例：

```bash
curl --get "${BASE_URL}/api/admin_data/exam_results" \
  --header "Accept: application/vnd.edusoho.v2+json" \
  --header "Access-Token: ${ACCESS_TOKEN}" \
  --data-urlencode "courseId=1400" \
  --data-urlencode "limit=100"
```

响应示例：

```json
{
  "data": [
    {
      "answerRecordId": 6201,
      "user": {"id": 18733, "nickname": "student_001", "truename": "测试学员"},
      "courseId": 1400,
      "taskId": 7873,
      "examTitle": "考试批阅",
      "status": "finished",
      "score": 18,
      "firstScore": 4,
      "highestScore": 18,
      "latestScore": 18,
      "passedStatus": "passed",
      "isPassed": true,
      "attemptCount": 2,
      "usedTimeSeconds": 156,
      "beginTime": "2026-08-20T08:50:00+08:00",
      "endTime": "2026-08-20T08:52:36+08:00",
      "reviewUserId": 1,
      "reviewTime": "2026-08-20T09:10:00+08:00"
    }
  ],
  "paging": {"total": 1, "offset": 0, "limit": 100}
}
```

## 订单数据

查询后台订单管理中的订单及其订单明细。只有超级管理员可以访问该接口。

```http
GET /api/admin_data/orders
```

### 查询参数

| 参数 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| `status` | string | 否 | 订单状态，例如 `created`、`paid`、`closed`、`refunded` |
| `payment` | string | 否 | 支付方式 |
| `source` | string | 否 | 订单来源 |
| `orderItemType` | string | 否 | 商品类型，例如 `course`、`classroom` |
| `buyer` | string | 否 | 买家用户名，精确匹配 |
| `mobile` | string | 否 | 买家认证手机号，精确匹配 |
| `createdTimeStart` | datetime | 否 | 订单创建时间下限 |
| `createdTimeEnd` | datetime | 否 | 订单创建时间上限 |
| `updatedTimeStart` | datetime | 否 | 订单更新时间下限 |
| `payTimeStart` | datetime | 否 | 支付时间下限 |
| `payTimeEnd` | datetime | 否 | 支付时间上限 |
| `offset` | integer | 否 | 分页偏移量 |
| `limit` | integer | 否 | 每页数量，最大 `100` |

### 订单响应字段

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| `id` | integer | 订单 ID |
| `sn` | string | 订单号 |
| `platformSn` | string | 第三方支付平台流水号 |
| `title` | string | 订单标题 |
| `status` | string | 订单状态 |
| `priceAmount` | integer | 原价，单位为最小货币单位 |
| `discountAmount` | integer | 优惠金额，单位为最小货币单位 |
| `payAmount` | integer | 应付金额，单位为最小货币单位 |
| `paidCoinAmount` | integer | 虚拟币实付金额，单位为最小货币单位 |
| `paidCashAmount` | integer | 现金实付金额，单位为最小货币单位 |
| `payment` | string | 支付方式 |
| `source` | string | 订单来源 |
| `buyer` | object | 买家信息，包含 `id`、`nickname`、`truename`、`email`、`verifiedMobile` |
| `items` | array | 订单明细 |
| `createdTime` | datetime | 创建时间 |
| `updatedTime` | datetime | 更新时间 |
| `payTime` | datetime | 支付时间 |

### 订单明细字段

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| `id` | integer | 订单明细 ID |
| `orderId` | integer | 订单 ID |
| `userId` | integer | 买家 ID |
| `title` | string | 商品名称 |
| `targetId` | integer | 商品目标 ID |
| `targetType` | string | 商品类型 |
| `status` | string | 明细状态 |
| `priceAmount` | integer | 商品原价，单位为最小货币单位 |
| `payAmount` | integer | 商品实付金额，单位为最小货币单位 |
| `createdTime` | datetime | 创建时间 |
| `updatedTime` | datetime | 更新时间 |
| `payTime` | datetime | 支付时间 |

请求示例：

```bash
curl --get "${BASE_URL}/api/admin_data/orders" \
  --header "Accept: application/vnd.edusoho.v2+json" \
  --header "Access-Token: ${ACCESS_TOKEN}" \
  --data-urlencode "updatedTimeStart=2026-08-01 00:00:00" \
  --data-urlencode "limit=100"
```

响应示例：

```json
{
  "data": [
    {
      "id": 7301,
      "sn": "2026082010300000001",
      "platformSn": "",
      "title": "示例课程",
      "status": "paid",
      "priceAmount": 1990,
      "discountAmount": 200,
      "payAmount": 1790,
      "paidCoinAmount": 0,
      "paidCashAmount": 1790,
      "payment": "alipay",
      "source": "self",
      "buyer": {
        "id": 18733,
        "nickname": "student_001",
        "truename": "测试学员",
        "email": "student@example.com",
        "verifiedMobile": "13800000000"
      },
      "items": [
        {
          "id": 7302,
          "orderId": 7301,
          "userId": 18733,
          "title": "示例课程",
          "targetId": 1400,
          "targetType": "course",
          "status": "paid",
          "priceAmount": 1990,
          "payAmount": 1790,
          "createdTime": "2026-08-20T10:30:00+08:00",
          "updatedTime": "2026-08-20T10:31:00+08:00",
          "payTime": "2026-08-20T10:31:00+08:00"
        }
      ],
      "createdTime": "2026-08-20T10:30:00+08:00",
      "updatedTime": "2026-08-20T10:31:00+08:00",
      "payTime": "2026-08-20T10:31:00+08:00"
    }
  ],
  "paging": {"total": 1, "offset": 0, "limit": 100}
}
```

接口不会返回订单快照、内部扩展字段等序列化数据。

## 课程目录

查询指定课程计划的章节、课时和任务目录元数据。接口不会返回活动扩展数据、媒体播放地址、下载地址或访问令牌。

```http
GET /api/admin_data/course_contents
```

### 查询参数

| 参数 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| `courseId` | integer | 是 | 课程计划 ID |
| `offset` | integer | 否 | 顶层目录分页偏移量 |
| `limit` | integer | 否 | 顶层目录每页数量，最大 `100` |

### 响应字段

目录项按实际类型返回以下字段；不适用的字段可能不出现：

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| `id` | integer | 目录项 ID |
| `title` | string | 标题 |
| `type` | string | 目录项类型，例如 `chapter`、`unit`、`lesson`、`task` |
| `seq` | integer | 排序序号 |
| `number` | integer | 展示编号 |
| `status` | string | 发布状态 |
| `isOptional` | boolean | 是否选修 |
| `categoryId` | integer | 所属章节或单元 ID |
| `courseId` | integer | 课程计划 ID |
| `activityId` | integer | 教学活动 ID |
| `length` | integer | 时长，单位由对应任务类型决定 |
| `startTime` | datetime | 开始时间，适用于直播等定时任务 |
| `endTime` | datetime | 结束时间，适用于直播等定时任务 |
| `tasks` | array | 当前目录项下的任务 |
| `children` | array | 当前目录项下的子目录 |

请求示例：

```bash
curl --get "${BASE_URL}/api/admin_data/course_contents" \
  --header "Accept: application/vnd.edusoho.v2+json" \
  --header "Access-Token: ${ACCESS_TOKEN}" \
  --data-urlencode "courseId=1400" \
  --data-urlencode "limit=100"
```

响应示例：

```json
{
  "data": [
    {
      "id": 8588,
      "title": "第一章",
      "type": "chapter",
      "seq": 1,
      "courseId": 1400,
      "tasks": [
        {
          "id": 7873,
          "title": "考试批阅",
          "type": "testpaper",
          "seq": 1,
          "status": "published",
          "isOptional": false,
          "courseId": 1400,
          "activityId": 7901
        }
      ]
    }
  ],
  "paging": {"total": 1, "offset": 0, "limit": 100}
}
```

## 课程资料元数据

查询已经关联到普通课程的资料元数据和文件唯一标识。接口不返回视频播放地址、文档下载地址或访问令牌。

```http
GET /api/admin_data/course_materials
```

### 查询参数

| 参数 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| `courseId` | integer | 是 | 课程计划 ID |
| `lessonId` | integer | 否 | 课时或任务关联 ID |
| `source` | string | 否 | 资料来源 |
| `offset` | integer | 否 | 分页偏移量 |
| `limit` | integer | 否 | 每页数量，最大 `100` |

### 响应字段

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| `id` | integer | 课程资料记录 ID |
| `fileId` | integer | 上传文件 ID |
| `cloudResourceId` | string | 云资源唯一标识 |
| `fileHashId` | string | 文件哈希标识 |
| `courseId` | integer | 课程计划 ID |
| `courseSetId` | integer | 课程 ID |
| `lessonId` | integer | 关联课时或任务 ID |
| `copyId` | integer | 复制来源资料 ID |
| `syncId` | integer | 同步来源资料 ID |
| `source` | string | 资料来源 |
| `type` | string | 资料所属类型；本接口固定查询普通课程资料 |
| `title` | string | 资料标题 |
| `description` | string | 资料描述 |
| `link` | string | 资料中保存的外部链接元数据，不是受保护文件的下载或播放地址 |
| `filename` | string | 文件名称 |
| `fileType` | string | 文件类型 |
| `fileSize` | integer | 文件大小，单位为字节 |
| `length` | integer | 音视频时长，单位为秒；不适用时为 `0` |
| `storage` | string | 存储类型，例如 `local`、`cloud` |
| `createdTime` | datetime | 资料创建时间 |

请求示例：

```bash
curl --get "${BASE_URL}/api/admin_data/course_materials" \
  --header "Accept: application/vnd.edusoho.v2+json" \
  --header "Access-Token: ${ACCESS_TOKEN}" \
  --data-urlencode "courseId=1400" \
  --data-urlencode "limit=100"
```

响应示例：

```json
{
  "data": [
    {
      "id": 9101,
      "fileId": 9201,
      "cloudResourceId": "resource-20260820-001",
      "fileHashId": "hash-20260820-001",
      "courseId": 1400,
      "courseSetId": 1323,
      "lessonId": 7873,
      "copyId": 0,
      "syncId": 0,
      "source": "coursematerial",
      "type": "course",
      "title": "课程讲义",
      "description": "第一章配套讲义",
      "link": "",
      "filename": "chapter-1.pdf",
      "fileType": "document",
      "fileSize": 1048576,
      "length": 0,
      "storage": "cloud",
      "createdTime": "2026-08-20T10:00:00+08:00"
    }
  ],
  "paging": {"total": 1, "offset": 0, "limit": 100}
}
```

> 课程文件库中“未使用”的文件尚未关联到课程，不属于课程资料，本接口不会返回。公开课资料也不在本接口的查询范围内。

## 数据口径与边界

| 数据 | 口径与边界 |
| --- | --- |
| 学员数据 | 只返回具有学员身份的用户；可通过 `fields` 控制个人信息字段 |
| 课程学习汇总 | 学习时长、必修任务完成数和完成率与后台学习统计导出保持一致 |
| 任务学习明细 | 返回查询范围内全部学员的任务记录，不限定为当前登录学员 |
| 考试成绩 | 成绩以当前答题报告为准；是否完成批阅应同时结合 `status` 和 `reviewTime` 判断 |
| 订单数据 | 字段以后台订单管理数据为基础；金额使用最小货币单位，不返回内部序列化数据 |
| 课程目录 | 只返回目录和任务元数据，不返回教学活动中的媒体详情 |
| 课程资料 | 只返回已关联的普通课程资料及唯一标识，不提供受保护资源的访问能力 |

## 推荐同步策略

### 学员增量同步

1. 首次同步从 `id_GT=0` 开始，并将 `limit` 设置为 `100`。
2. 按响应中的最大 `id` 更新下一次请求的 `id_GT`。
3. 如需同步已存在学员的资料变更，同时使用 `updatedTimeStart` 定期补偿同步。

### 订单增量同步

订单可能在创建后发生支付、关闭或退款等状态变化。建议使用 `updatedTimeStart` 作为主要增量条件，并根据业务需要结合 `createdTimeStart`、`payTimeStart` 查询。

### 学习与考试数据同步

学习记录和考试结果可能持续更新。建议按课程分批同步，并保存最近一次同步时间；下一次请求预留一小段重叠时间，再由调用方按记录 ID 去重，以避免边界时间的数据遗漏。

### 分页遍历

每次请求完成后，将 `offset` 增加当前 `limit`。当 `offset + data.length` 大于或等于 `paging.total` 时，本轮遍历结束。
