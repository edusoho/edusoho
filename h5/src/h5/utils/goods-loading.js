// The H5 interceptor returns API business errors as { code, message }.
// Axios network/timeout errors can also carry a transport-specific string code.
export function isRetryableRead(error) {
  const status = error && error.response && error.response.status;
  if (status) return status >= 500 || status === 408 || status === 429;
  const code = error && error.code;
  // ApiBundle ErrorCode: throttled, internal error and unavailable. The H5
  // interceptor drops the HTTP status and keeps only the API error object.
  if ([3, 7, 8].includes(Number(code))) return true;
  return !code || ['ECONNABORTED', 'ETIMEDOUT', 'ERR_NETWORK'].includes(code);
}

export function redirectsToLogin(error) {
  return !!error && [5, 4040117].includes(Number(error.code));
}

export function readFailure(error) {
  const retryable = isRetryableRead(error);
  return {
    status: 'error',
    retryable,
    errorText: retryable ? '加载失败' : (error && error.message) || '加载失败',
  };
}
