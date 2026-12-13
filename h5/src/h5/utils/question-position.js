const POSITION_KEY_PREFIX = 'edusoho:h5:item-bank-position';
const POSITION_QUERY_KEYS = [
  'courseId',
  'targetId',
  'taskId',
  'resultId',
  'exerciseId',
  'exerciseResultId',
  'homeworkId',
  'homeworkResultId',
  'answerRecordId',
];

export function normalizeQuestionIndex(value, total, fallback) {
  const questionTotal = Number(total);
  const fallbackIndex = Number.isFinite(Number(fallback)) ? Number(fallback) : 0;

  if (!questionTotal || questionTotal <= 0) {
    return 0;
  }

  const index = parseInt(value, 10);

  if (Number.isNaN(index)) {
    return Math.min(Math.max(fallbackIndex, 0), questionTotal - 1);
  }

  return Math.min(Math.max(index, 0), questionTotal - 1);
}

export function shouldRenderQuestion(index, currentIndex, total, buffer) {
  const safeBuffer = Math.max(parseInt(buffer, 10) || 0, 0);
  const normalizedCurrent = normalizeQuestionIndex(currentIndex, total, 0);

  return Math.abs(Number(index) - normalizedCurrent) <= safeBuffer;
}

export function rememberQuestionIndex(storage, key, index, total) {
  if (!storage || !key) {
    return;
  }

  try {
    storage.setItem(
      key,
      JSON.stringify({
        index: normalizeQuestionIndex(index, total, 0),
        updatedAt: Date.now(),
      }),
    );
  } catch (error) {
    // Some embedded browsers disable sessionStorage; ignore and keep navigation usable.
  }
}

export function getStoredQuestionIndex(storage, key, total, fallback) {
  if (!storage || !key) {
    return normalizeQuestionIndex(fallback, total, 0);
  }

  try {
    const value = storage.getItem(key);

    if (!value) {
      return normalizeQuestionIndex(fallback, total, 0);
    }

    const data = JSON.parse(value);

    return normalizeQuestionIndex(data.index, total, fallback);
  } catch (error) {
    return normalizeQuestionIndex(fallback, total, 0);
  }
}

export function getQuestionPositionKey(route) {
  const routeName = route && route.name ? route.name : 'unknown';
  const query = route && route.query ? route.query : {};
  const identifiers = POSITION_QUERY_KEYS.reduce((items, key) => {
    if (query[key] !== undefined && query[key] !== null && query[key] !== '') {
      items.push(`${key}=${query[key]}`);
    }

    return items;
  }, []);

  if (!identifiers.length && route) {
    identifiers.push(`path=${route.path || route.fullPath || 'unknown'}`);
  }

  return `${POSITION_KEY_PREFIX}:${routeName}:${identifiers.join('&')}`;
}
