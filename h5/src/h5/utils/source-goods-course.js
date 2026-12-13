const PREVIEW_ROUTE_TYPES = {
  video: 'course_try',
  audio: 'course_try',
  ppt: 'course_try',
  text: 'course_web',
  doc: 'course_web',
};

const SOURCE_GOODS_ENTRY_STATE_KEY = 'sourceGoodsEntryId';

function toPositiveInteger(value) {
  const id = Number(value);

  return Number.isInteger(id) && id > 0 ? id : 0;
}

function isPreviewableTask(task) {
  const taskId = toPositiveInteger(task && task.id);

  return taskId > 0 && Boolean(task && PREVIEW_ROUTE_TYPES[task.type]);
}

export function getSourceGoodsQuery(route) {
  const fromGoodsId = toPositiveInteger(
    route && route.query && route.query.fromGoodsId,
  );

  if (!fromGoodsId) {
    return {};
  }

  return { fromGoodsId };
}

export function getSourceGoodsFlowId(route) {
  const { fromGoodsId } = getSourceGoodsQuery(route);
  if (fromGoodsId) {
    return fromGoodsId;
  }

  const redirect = route && route.query && route.query.redirect;
  if (typeof redirect !== 'string') {
    return 0;
  }

  let decodedRedirect = redirect;
  try {
    decodedRedirect = decodeURIComponent(redirect);
  } catch (e) {
    decodedRedirect = redirect;
  }

  const match = decodedRedirect.match(/[?&]fromGoodsId=([^&#]+)/);

  return toPositiveInteger(match && match[1]);
}

export function getExternalSourceGoodsId(route, currentGoodsId) {
  const { fromGoodsId } = getSourceGoodsQuery(route);
  const goodsId = toPositiveInteger(currentGoodsId);

  if (!fromGoodsId || !goodsId || fromGoodsId === goodsId) {
    return 0;
  }

  return fromGoodsId;
}

export function buildSourceGoodsRoute(fromGoodsId) {
  const goodsId = toPositiveInteger(fromGoodsId);

  if (!goodsId) {
    return null;
  }

  return {
    path: `/goods/${goodsId}/show`,
  };
}

export function buildSourceCourseGoodsRoute({
  courseGoodsId,
  fromGoodsId,
}) {
  const goodsId = toPositiveInteger(courseGoodsId);
  const sourceGoodsId = toPositiveInteger(fromGoodsId);

  if (!goodsId || !sourceGoodsId || goodsId === sourceGoodsId) {
    return null;
  }

  return {
    path: `/goods/${goodsId}/show`,
    query: {
      fromGoodsId: sourceGoodsId,
    },
  };
}

export function isSourceGoodsUserLoggedIn(sourceGoods, fallback) {
  if (sourceGoods && typeof sourceGoods.isLogin === 'boolean') {
    return sourceGoods.isLogin;
  }

  return Boolean(fallback);
}

export function decideSourceCourseAccess({
  sourceGoods,
  courseStatus,
  isLoggedIn,
  allowAnonymousPreview,
  trialTask,
  fromGoodsEntry,
}) {
  if (!sourceGoods || !sourceGoods.valid) {
    return 'legacy';
  }

  if (sourceGoods.status && sourceGoods.status !== 'published') {
    return 'goods';
  }

  if (courseStatus && courseStatus !== 'published') {
    return 'goods';
  }

  const hasTrialTask = isPreviewableTask(trialTask);

  if (isLoggedIn) {
    if (sourceGoods.isMember) {
      return 'learn';
    }

    return hasTrialTask ? 'preview' : 'join';
  }

  if (!allowAnonymousPreview) {
    return 'login';
  }

  if (hasTrialTask) {
    return 'preview';
  }

  return fromGoodsEntry ? 'login' : 'goods';
}

export function buildSourceCoursePreviewRoute({
  courseId,
  fromGoodsId,
  task,
}) {
  if (!isPreviewableTask(task)) {
    return null;
  }

  const routeName = PREVIEW_ROUTE_TYPES[task.type];
  const query = {
    courseId: Number(courseId),
    taskId: Number(task.id),
    fromGoodsId: Number(fromGoodsId),
  };

  if (routeName === 'course_try') {
    query.sourceType = task.type;
  } else {
    query.type = task.type;
    query.preview = 1;
  }

  return {
    name: routeName,
    query,
  };
}

export function shouldReturnToSourceGoods({ route, sourceGoods }) {
  const { fromGoodsId } = getSourceGoodsQuery(route);
  if (
    !fromGoodsId ||
    !sourceGoods ||
    !sourceGoods.valid ||
    Number(sourceGoods.id) !== fromGoodsId
  ) {
    return false;
  }

  const isPreviewRoute =
    route.name === 'course_try' ||
    (route.name === 'course_web' && Number(route.query.preview) === 1);
  const isSourceCourseGoodsRoute =
    route.name === 'goods_show' &&
    getExternalSourceGoodsId(route, route.params && route.params.id) > 0;

  return route.name === 'course' || isPreviewRoute || isSourceCourseGoodsRoute;
}

export function getSourceGoodsBackAction({
  route,
  sourceGoods,
  historyState,
}) {
  if (!shouldReturnToSourceGoods({ route, sourceGoods })) {
    return null;
  }

  const { fromGoodsId } = getSourceGoodsQuery(route);
  const historySourceGoodsId = Number(
    historyState && historyState[SOURCE_GOODS_ENTRY_STATE_KEY],
  );

  return historySourceGoodsId === fromGoodsId ? 'history' : 'replace';
}

export function markSourceGoodsHistoryEntry({
  history,
  fromGoodsId,
}) {
  const sourceGoodsId = toPositiveInteger(fromGoodsId);
  if (!sourceGoodsId || !history || typeof history.replaceState !== 'function') {
    return false;
  }

  history.replaceState(
    {
      ...(history.state || {}),
      [SOURCE_GOODS_ENTRY_STATE_KEY]: sourceGoodsId,
    },
    '',
  );

  return true;
}
