/* eslint-env jest */

import report from '@/mixins/course/report';
import * as utils from '@/utils/utils';

jest.mock('@/api/index', () => ({}));
jest.mock('@/utils/on-status.js', () => ({
  closedToast: jest.fn(),
}));

describe('course player reporting', () => {
  beforeEach(() => {
    localStorage.clear();
  });

  test('includes the current playback position in the start event', () => {
    const playKey = 'playback_1_resource';
    const start = jest.fn();
    localStorage.setItem(playKey, '37.8');

    report.methods.reprtData.call({
      reportData: {
        courseId: 1,
        taskId: 2,
      },
      isFinish: false,
      sign: '',
      playKey,
      start,
      reportTaskEvent: jest.fn(),
    });

    expect(start).toHaveBeenCalledWith(
      {
        eventName: 'doing',
        ContinuousReport: false,
        watchTime: null,
      },
      {
        client: 'h5',
        lastLearnTime: 37,
      },
    );
  });
});

describe('course player playback rate', () => {
  test('applies a mobile playback-rate selection immediately', () => {
    const player = {
      setPlaybackRate: jest.fn(),
    };
    const select = document.createElement('select');
    const option = document.createElement('option');
    option.value = '1.5';
    select.id = 'setPlaybackRate';
    select.className = 'es-player-select';
    select.appendChild(option);
    document.body.appendChild(select);

    const unbind = utils.bindPlayerPlaybackRateChange(player);
    select.value = '1.5';
    select.dispatchEvent(new Event('change', { bubbles: true }));

    expect(player.setPlaybackRate).toHaveBeenCalledWith('1.5');

    unbind();
    select.remove();
  });
});

describe('course player settings modal', () => {
  test('only lets the player that opened the modal save its settings', () => {
    const selectModalClick = jest.fn();

    function Player() {
      this.eventHandlers = {};
    }

    Player.prototype.on = function(eventName, handler) {
      this.eventHandlers[eventName] = this.eventHandlers[eventName] || [];
      this.eventHandlers[eventName].push(handler);
    };
    Player.prototype.trigger = function(eventName, data) {
      (this.eventHandlers[eventName] || []).forEach(handler => handler(data));
    };
    Player.prototype.initSelectModalHandler = function() {
      this.on('popSelectModal', () => {
        this.selectModalData = {};
      });
    };
    Player.prototype.selectModalClick = selectModalClick;

    utils.guardPlayerSelectModalOwner(Player);

    const firstPlayer = new Player();
    firstPlayer.initSelectModalHandler();
    firstPlayer.trigger('popSelectModal');

    const secondPlayer = new Player();
    secondPlayer.initSelectModalHandler();
    secondPlayer.trigger('popSelectModal');

    const saveEvent = { target: { className: 'es-player-cbox' } };
    firstPlayer.selectModalClick(saveEvent);
    secondPlayer.selectModalClick(saveEvent);

    expect(selectModalClick).toHaveBeenCalledTimes(1);
    expect(selectModalClick.mock.instances[0]).toBe(secondPlayer);
  });

  test('treats a tap on the outer confirm button as a confirm action', () => {
    const selectModalClick = jest.fn();

    function Player() {
      this.eventHandlers = {};
    }

    Player.prototype.on = function(eventName, handler) {
      this.eventHandlers[eventName] = this.eventHandlers[eventName] || [];
      this.eventHandlers[eventName].push(handler);
    };
    Player.prototype.trigger = function(eventName, data) {
      (this.eventHandlers[eventName] || []).forEach(handler => handler(data));
    };
    Player.prototype.initSelectModalHandler = function() {};
    Player.prototype.selectModalClick = selectModalClick;

    utils.guardPlayerSelectModalOwner(Player);

    const player = new Player();
    player.initSelectModalHandler();
    player.trigger('popSelectModal');

    const buttons = document.createElement('div');
    buttons.className = 'es-player-dialog-buttons';
    buttons.innerHTML = '<button><div class="es-player-cbox">确定</div></button>';
    const button = buttons.querySelector('button');

    player.selectModalClick({ target: button });

    expect(selectModalClick).toHaveBeenCalledTimes(1);
    expect(selectModalClick.mock.calls[0][0].target.className).toBe(
      'es-player-cbox',
    );
  });

  test('forces the settings modal into its own iOS hit-test layer', () => {
    document.body.innerHTML = `
      <div id="es-player-dialog-container">
        <div class="es-player-dialog">
          <div class="es-player-dialog-buttons">
            <button><div class="es-player-cbox">确定</div></button>
          </div>
        </div>
        <div class="es-player-overlay"></div>
      </div>
    `;

    utils.stabilizePlayerSelectModal();

    const container = document.getElementById('es-player-dialog-container');
    const dialog = container.querySelector('.es-player-dialog');
    const overlay = container.querySelector('.es-player-overlay');
    const button = container.querySelector('button');

    expect(container.style.transform).toBe('');
    expect(container.style.isolation).toBe('isolate');
    expect(overlay.style.position).toBe('fixed');
    expect(overlay.style.left).toBe('0px');
    expect(overlay.style.right).toBe('0px');
    expect(dialog.style.zIndex).toBe('2');
    expect(button.style.touchAction).toBe('manipulation');
  });
});

describe('course player subtitles', () => {
  test('converts a mobile text-track selection to a numeric index', () => {
    const setTextTrack = jest.fn();
    const player = { setTextTrack };

    utils.normalizePlayerTextTrackIndex(player);
    player.setTextTrack('1');

    expect(setTextTrack).toHaveBeenCalledWith(1);
  });

  test('preserves the numeric index used to turn subtitles off', () => {
    const setTextTrack = jest.fn();
    const player = { setTextTrack };

    utils.normalizePlayerTextTrackIndex(player);
    player.setTextTrack('-1');

    expect(setTextTrack).toHaveBeenCalledWith(-1);
  });
});
