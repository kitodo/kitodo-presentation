/**
 * @jest-environment jsdom
 */

// @ts-check

import { afterEach, describe, expect, jest, test } from '@jest/globals';

import DlfMediaPlayer from 'DlfMediaPlayer/DlfMediaPlayer';

/**
 * @param {number} [playbackRate=1]
 */
function createPlayer(playbackRate = 1) {
  const instance = Object.create(DlfMediaPlayer.prototype);
  let currentRate = playbackRate;
  instance.temporaryTrickPlay = null;
  instance.video = { defaultPlaybackRate: 1 };
  instance.player = {
    getPlaybackRate: () => currentRate,
    trickPlay: jest.fn((/** @type {number} */ rate) => {
      currentRate = rate;
    }),
    cancelTrickPlay: jest.fn(() => {
      currentRate = 1;
    }),
  };
  return instance;
}

describe('temporary trick play', () => {
  afterEach(() => {
    jest.restoreAllMocks();
  });

  test('does not cancel a playback rate selected by the user', () => {
    jest.spyOn(console, 'trace').mockImplementation(() => {});
    const player = createPlayer(2);

    expect(player.cancelTrickPlay()).toBe(false);
    expect(player.player.getPlaybackRate()).toBe(2);
  });

  test('does not claim a rate already selected by the user', () => {
    jest.spyOn(console, 'log').mockImplementation(() => {});
    jest.spyOn(console, 'trace').mockImplementation(() => {});
    const player = createPlayer(2);

    player.ensureTrickPlay(2);
    player.cancelTrickPlay();

    expect(player.player.getPlaybackRate()).toBe(2);
  });

  test.each([4, -4])(
    'restores the selected rate after temporary trick play at %s',
    (/** @type {number} */ rate) => {
      jest.spyOn(console, 'log').mockImplementation(() => {});
      jest.spyOn(console, 'trace').mockImplementation(() => {});
      const player = createPlayer(2);

      player.ensureTrickPlay(rate);
      player.cancelTrickPlay();

      expect(player.player.getPlaybackRate()).toBe(2);
      expect(player.player.trickPlay).toHaveBeenLastCalledWith(2, false);
      expect(player.player.cancelTrickPlay).not.toHaveBeenCalled();
    },
  );

  test('uses Shaka cancellation when the previous rate was the default', () => {
    jest.spyOn(console, 'log').mockImplementation(() => {});
    jest.spyOn(console, 'trace').mockImplementation(() => {});
    const player = createPlayer();

    player.ensureTrickPlay(4);
    player.cancelTrickPlay();

    expect(player.player.getPlaybackRate()).toBe(1);
    expect(player.player.cancelTrickPlay).toHaveBeenCalledTimes(1);
  });

  test('does not cancel after another action changed the rate', () => {
    jest.spyOn(console, 'log').mockImplementation(() => {});
    jest.spyOn(console, 'trace').mockImplementation(() => {});
    const player = createPlayer();

    player.ensureTrickPlay(4);
    player.player.trickPlay(2);
    player.cancelTrickPlay();

    expect(player.player.getPlaybackRate()).toBe(2);
  });
});
