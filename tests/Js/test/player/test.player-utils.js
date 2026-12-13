const assert = require('chai').assert;
const sinon = require('sinon');
const {
  normalizePlayerTextTrackIndex,
  normalizeTextTracks,
} = require('test-src/app/js/player/player-utils.js');

describe('app/js/player/player-utils', function() {
  it('converts mobile subtitle selections to numeric indexes', function() {
    const setTextTrack = sinon.spy();
    const player = { setTextTrack };

    normalizePlayerTextTrackIndex(player);
    player.setTextTrack('1');
    player.setTextTrack('-1');

    assert(setTextTrack.calledWithExactly(1));
    assert(setTextTrack.calledWithExactly(-1));
  });

  it('converts subtitle indexes at the SDK message transport layer', function() {
    const sendToPlayer = sinon.spy();
    const player = { sendToPlayer };

    normalizePlayerTextTrackIndex(player);
    player.sendToPlayer('setTextTrack', '1');
    player.sendToPlayer('setPlaybackRate', '1.5');

    assert(sendToPlayer.calledWithExactly('setTextTrack', 1));
    assert(sendToPlayer.calledWithExactly('setPlaybackRate', '1.5'));
  });

  it('keeps subtitle normalization when the SDK installs its proxy method later', function() {
    const sendToPlayer = sinon.spy();
    const player = { sendToPlayer };

    normalizePlayerTextTrackIndex(player);
    player.setTextTrack = trackIndex => player.sendToPlayer('setTextTrack', trackIndex);
    player.setTextTrack('1');

    assert(sendToPlayer.calledWithExactly('setTextTrack', 1));
  });

  it('keeps subtitle tracks when a default track already exists', function() {
    const textTracks = normalizeTextTracks([
      {name: 'Chinese', url: '/zh.vtt', default: true},
      {name: 'English', url: '/en.vtt'},
    ]);

    assert.deepEqual(textTracks, [
      {label: 'Chinese', src: '/zh.vtt', default: true},
      {label: 'English', src: '/en.vtt', default: false},
    ]);
  });

  it('sets the first subtitle track as default when no default exists', function() {
    const textTracks = normalizeTextTracks([
      {name: 'Chinese', url: '/zh.vtt'},
      {name: 'English', url: '/en.vtt'},
    ]);

    assert.isTrue(textTracks[0].default);
    assert.isFalse(textTracks[1].default);
  });

  it('keeps missing page subtitles empty so cloud subtitles can be used', function() {
    assert.deepEqual(normalizeTextTracks(), []);
  });
});
