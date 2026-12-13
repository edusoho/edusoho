const normalizePlayerTextTrackIndex = player => {
  if (!player) {
    return;
  }

  if (typeof player.sendToPlayer === 'function' && !player.sendToPlayer.isTextTrackIndexNormalized) {
    const sendToPlayer = player.sendToPlayer.bind(player);
    const normalizedSendToPlayer = (command, options) => {
      return sendToPlayer(command, command === 'setTextTrack' ? Number(options) : options);
    };
    normalizedSendToPlayer.isTextTrackIndexNormalized = true;
    player.sendToPlayer = normalizedSendToPlayer;
  }

  if (typeof player.setTextTrack === 'function' && !player.setTextTrack.isTextTrackIndexNormalized) {
    const setTextTrack = player.setTextTrack.bind(player);
    const normalizedSetTextTrack = trackIndex => setTextTrack(Number(trackIndex));
    normalizedSetTextTrack.isTextTrackIndexNormalized = true;
    player.setTextTrack = normalizedSetTextTrack;
  }
};

const normalizeTextTracks = subtitles => {
  const textTracks = (subtitles || []).map(subtitle => ({
    label: subtitle.name,
    src: subtitle.url,
    'default': ('default' in subtitle) ? subtitle['default'] : false,
  }));

  if (textTracks.length > 0 && !textTracks.some(textTrack => textTrack['default'])) {
    textTracks[0]['default'] = true;
  }

  return textTracks;
};

export { normalizePlayerTextTrackIndex, normalizeTextTracks };
