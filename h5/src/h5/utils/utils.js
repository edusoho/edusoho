const debounce = (fn, wait) => {
  let timeout = null; // 使用闭包，缓存变量
  return function() {
    if (timeout !== null) {
      console.log('清除定时器啦');
      clearTimeout(timeout); // 清除这个定时器
    }
    timeout = setTimeout(fn, wait);
  };
};
const throttle = (func, delay) => {
  console.log(func);
  let timer = null; // 使用闭包，缓存变量
  let prev = Date.now(); // 最开始进入滚动的时间
  return function() {
    const context = this; // this指向window
    const args = arguments;
    const now = Date.now();
    const remain = delay - (now - prev); // 剩余时间
    clearTimeout(timer);
    // 如果剩余时间小于0，就立刻执行
    if (remain <= 0) {
      func.apply(context, args);
      prev = Date.now();
    } else {
      timer = setTimeout(func, remain);
    }
  };
};
const GetUrlParam = paraName => {
  const url = document.location.toString();
  const arrObj = url.split('?');
  if (arrObj.length > 1) {
    const arrPara = arrObj[1].split('&');
    let arr;
    for (let i = 0; i < arrPara.length; i += 1) {
      arr = arrPara[i].split('=');
      if (arr != null && arr[0] === paraName) {
        return arr[1];
      }
    }
    return '';
  }
  return '';
};

const bindPlayerPlaybackRateChange = player => {
  const handlePlaybackRateChange = event => {
    const target = event.target;
    if (
      !target ||
      target.id !== 'setPlaybackRate' ||
      !target.classList.contains('es-player-select') ||
      !player ||
      typeof player.setPlaybackRate !== 'function'
    ) {
      return;
    }

    player.setPlaybackRate(target.value);
  };

  document.addEventListener('change', handlePlaybackRateChange);

  return () => {
    document.removeEventListener('change', handlePlaybackRateChange);
  };
};

let activePlayerSelectModalOwner = null;

const getPlayerSelectModalActionTarget = target => {
  if (!target || typeof target.closest !== 'function') {
    return target;
  }

  const overlay = target.closest('.es-player-overlay');
  if (overlay) {
    return overlay;
  }

  const confirm = target.closest('.es-player-cbox');
  if (confirm) {
    return confirm;
  }

  const confirmButton = target.closest('.es-player-dialog-buttons button');
  return confirmButton
    ? confirmButton.querySelector('.es-player-cbox')
    : target;
};

const stabilizePlayerSelectModal = () => {
  const container = document.getElementById('es-player-dialog-container');
  if (!container) {
    return;
  }

  // Keep the fixed container as the viewport reference. Applying a transform
  // here makes iOS Safari constrain the fixed overlay to the container margins.
  container.style.isolation = 'isolate';
  container.style.pointerEvents = 'auto';

  const overlay = container.querySelector('.es-player-overlay');
  if (overlay) {
    overlay.style.position = 'fixed';
    overlay.style.top = '0';
    overlay.style.right = '0';
    overlay.style.bottom = '0';
    overlay.style.left = '0';
    overlay.style.pointerEvents = 'auto';
  }

  const dialog = container.querySelector('.es-player-dialog');
  if (dialog) {
    dialog.style.webkitTransform = 'translate3d(0, 0, 0)';
    dialog.style.transform = 'translate3d(0, 0, 0)';
    dialog.style.zIndex = '2';
  }

  const confirmButton = container.querySelector('.es-player-dialog-buttons button');
  if (confirmButton) {
    confirmButton.style.position = 'relative';
    confirmButton.style.zIndex = '3';
    confirmButton.style.pointerEvents = 'auto';
    confirmButton.style.touchAction = 'manipulation';
  }
};

const guardPlayerSelectModalOwner = Player => {
  const prototype = Player && Player.prototype;
  if (
    !prototype ||
    typeof prototype.initSelectModalHandler !== 'function' ||
    typeof prototype.selectModalClick !== 'function' ||
    prototype.selectModalClick.isSelectModalOwnerGuarded
  ) {
    return;
  }

  const initSelectModalHandler = prototype.initSelectModalHandler;
  const selectModalClick = prototype.selectModalClick;
  const guardedSelectModalClick = function(event) {
    const target = getPlayerSelectModalActionTarget(event && event.target);
    const className = target && target.className;
    const isSelectModalAction =
      className === 'es-player-cbox' || className === 'es-player-overlay';

    if (isSelectModalAction && activePlayerSelectModalOwner !== this) {
      return;
    }

    if (target && event && target !== event.target) {
      return selectModalClick.call(this, { target });
    }

    return selectModalClick.call(this, event);
  };

  guardedSelectModalClick.isSelectModalOwnerGuarded = true;
  prototype.selectModalClick = guardedSelectModalClick;
  prototype.initSelectModalHandler = function() {
    const result = initSelectModalHandler.call(this);

    if (typeof this.on === 'function') {
      this.on('popSelectModal', () => {
        activePlayerSelectModalOwner = this;
        stabilizePlayerSelectModal();
      });
    }

    return result;
  };
};

const normalizePlayerTextTrackIndex = player => {
  if (!player || typeof player.setTextTrack !== 'function') {
    return;
  }

  const setTextTrack = player.setTextTrack.bind(player);
  player.setTextTrack = trackIndex => setTextTrack(Number(trackIndex));
};

export {
  debounce,
  throttle,
  GetUrlParam,
  bindPlayerPlaybackRateChange,
  getPlayerSelectModalActionTarget,
  guardPlayerSelectModalOwner,
  normalizePlayerTextTrackIndex,
  stabilizePlayerSelectModal,
};
