import Vue from 'vue';

export function observeStartup(router, feedback, errorText) {
  let mounted = false;
  let confirmed = false;
  let complete = false;

  function finish() {
    if (!mounted || !confirmed || complete) return;
    Vue.nextTick(() => {
      if (complete) return;
      complete = true;
      removeHook();
      if (feedback) feedback.remove();
    });
  }

  function failed(error) {
    // The old WAP site redirect intentionally rejects with false.
    if (!complete && feedback && error !== false) {
      feedback.textContent = errorText;
    }
  }

  const removeHook = router.afterEach(() => {
    confirmed = true;
    finish();
  });

  router.onError(error => {
    // Vue Router logs errors itself only when no error callback is registered.
    console.error(error);
    failed(error);
  });

  return {
    mounted() {
      mounted = true;
      finish();
    },
    failed,
  };
}
