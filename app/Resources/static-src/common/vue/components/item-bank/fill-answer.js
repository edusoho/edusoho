/**
 * 填空题：题干 HTML 与答案文本之间的转换。
 *
 * 题干里用 [[答案]] 表示一个空，答案本身是纯文本。历史上答案直接从题干 HTML
 * 中截取，且回填时又把答案原样拼回题干，导致：
 *   - 答案里混入格式标签和 HTML 实体（如 </u>&lt;p&gt;<u>，显示为“乱码”）；
 *   - 答案里的 <p>、<body> 被编辑器当成标签解析，题干被拆行、[[ ]] 被拆散。
 * 这里统一做「取答案时反转义 + 去标签、回填时转义」，保证答案是纯文本。
 */

const FILL_REGEX = /\[\[(?:[^[\]]+|\[[^[\]]+\])+\]\]/g;

/**
 * 把题干里截出来的 HTML 片段还原成用户看到的纯文本（会去掉格式标签）。
 * </u>&lt;p&gt;<u>  =>  <p>
 */
export function decodeFillAnswer(raw) {
  if (raw === undefined || raw === null) {
    return "";
  }

  const text = String(raw);
  if (!/[<&]/.test(text) || typeof document === "undefined") {
    return text;
  }

  const holder = document.createElement("div");
  holder.innerHTML = text;

  return (holder.textContent || "").replace(/\u00a0/g, " ").trim();
}

/**
 * 只反解 HTML 实体，不剥标签：历史答案里可能已经是 &lt;p&gt;，需要先还原再转义。
 */
function decodeEntities(text) {
  if (!text.includes("&") || typeof document === "undefined") {
    return text;
  }

  // textarea 的内容按纯文本解析，标签会原样保留，只有实体被还原
  const holder = document.createElement("textarea");
  holder.innerHTML = text;

  return holder.value;
}

/**
 * 把纯文本答案转义成可以安全放进题干 HTML 的形式。
 * <p>  =>  &lt;p&gt;，已是实体的历史数据 => &lt;p&gt;
 */
export function escapeFillAnswer(text) {
  return decodeEntities(String(text === undefined || text === null ? "" : text))
    .replace(/\u00a0/g, " ")
    .trim()
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;");
}

/**
 * 从题干 HTML 解析出答案数组（纯文本）。
 */
export function parseFillAnswers(stemHtml) {
  const answers = [];
  if (!stemHtml) {
    return answers;
  }

  let match;
  FILL_REGEX.lastIndex = 0;
  while ((match = FILL_REGEX.exec(stemHtml)) !== null) {
    answers.push(decodeFillAnswer(match[0].substring(2, match[0].length - 2)));
  }

  return answers;
}

/**
 * 把答案回填进题干，答案会被转义，不会破坏题干结构。
 */
export function fillAnswersToStem(stemHtml, answers) {
  let index = 0;

  return String(stemHtml || "").replace(FILL_REGEX, () => {
    const answer = answers && answers[index] !== undefined ? answers[index] : "";
    index += 1;

    return "[[" + escapeFillAnswer(answer) + "]]";
  });
}

/**
 * 预览/解析展示用：把题干里的 [[答案]] 换成 (1)、(2) 占位，避免直接露出答案。
 * 空占位 [[]]（导入数据）同样算一个空；标签属性里的 [[...]] 原样保留；
 * 答案本身带一层方括号时也按一个空处理。
 */
export function formatFillStem(stemHtml) {
  const placeholders = [];
  const protectedText = String(stemHtml || "").replace(/<[^>]+>/g, (tag) => {
    return tag.replace(/\[\[.*?\]\]/g, (match) => {
      placeholders.push(match);

      return `__FILL_PLACEHOLDER_${placeholders.length - 1}__`;
    });
  });

  let index = 0;
  const replaced = protectedText.replace(
    /\[\[(?:[^[\]]+|\[[^[\]]+\])*\]\]/g,
    () => {
      index += 1;

      return `<span class="ibs-stem-fill-blank">(${index})</span>`;
    }
  );

  return replaced.replace(/__FILL_PLACEHOLDER_(\d+)__/g, (_, i) => {
    return placeholders[Number(i)];
  });
}
