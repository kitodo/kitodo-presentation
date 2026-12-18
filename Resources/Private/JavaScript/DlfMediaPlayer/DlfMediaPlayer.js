/**
 * (c) Kitodo. Key to digital objects e.V. <contact@kitodo.org>
 *
 * This file is part of the Kitodo and TYPO3 projects.
 *
 * @license GNU General Public License version 3 or later.
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

// @ts-check

import shaka from 'shaka-player/dist/shaka-player.ui';

import { checkFullscreenEnabled, clamp, e } from 'lib/util';
import Environment from 'lib/Environment';
import EventManager from 'lib/EventManager';

import { action } from 'DlfMediaPlayer/lib/action';
import { isPlayerMode } from 'DlfMediaPlayer/lib/util';
import Chapters from 'DlfMediaPlayer/Chapters';
import Markers from 'DlfMediaPlayer/Markers';
import ShakaFrontend from 'DlfMediaPlayer/frontend/ShakaFrontend';
import VariantGroups from 'DlfMediaPlayer/VariantGroups';
import FrameStepper from 'DlfMediaPlayer/lib/FrameStepper';

/**
 * Emits the following custom events:
 * - {@link dlf.media.ChapterChangeEvent}
 */
export default class DlfMediaPlayer extends HTMLElement {
  /** @private */
  static hasInstalledPolyfills = false;

  constructor() {
    super();

    if (!DlfMediaPlayer.hasInstalledPolyfills) {
      shaka.polyfill.installAll();
      DlfMediaPlayer.hasInstalledPolyfills = true;
    }

    /**
     * @protected
     * @type {dlf.media.PlayerConfig | null}
     */
    this.config = null;

    /** @protected */
    this.env = new Environment();

    /** @protected */
    this.eventMgr_ = new EventManager();

    /**
     * @type {ReturnType<this['constantDefaults']>}
     *
     * @protected
     */
    // @ts-expect-error
    this.constants = this.constantDefaults();

    /** @private Avoid naming conflicts with child classes */
    this.dlf = {
      handlers: {
        onDomContentLoaded: this.onDomContentLoaded.bind(this),
        onPlayerErrorEvent: this.onPlayerErrorEvent.bind(this),
        onTrackChange: this.onTrackChange.bind(this),
        onTick: this.onTick.bind(this),
        onPlay: this.onPlay.bind(this),
      },
    };

    /**
     *
     * @type {HTMLVideoElement}
     *
     * @readonly
     *
     * @protected
     */
    this.video = e('video', {
      id: this.env.mkid(),
      className: "dlf-media",
      crossOrigin: 'anonymous'
    });

    /**
     * The object that has caused current pause state, if any.
     *
     * See {@link pauseOn} and {@link resumeOn}.
     *
     * @type {any}
     *
     * @private
     */
    this.videoPausedOn = null;

    /**
     * The temporary seek rate and the playback rate to restore afterwards.
     *
     * @type {{ rate: number, previousRate: number } | null}
     *
     * @private
     */
    this.temporaryTrickPlay = null;

    /**
     * @type {dlf.media.Source | null}
     *
     * @private
     */
    this.currentSource = null;

    /**
     * @type {dlf.media.TimeRange | null}
     * @protected
     */
    this.timeRange = null;

    /**
     * @type {shaka.Player}
     *
     * @private
     */
    this.player = new shaka.Player();
    this.player.attach(this.video);

    /**
     * @type {dlf.media.Fps | null}
     *
     * @private
     */
    this.fps = null;

    /**
     * @type {VariantGroups | null}
     *
     * @private
     */
    this.variantGroups = null;

    /**
     * @type {Chapters}
     *
     * @private
     */
    this.chapters_ = new Chapters([]);

    /**
     * @type {dlf.media.Chapter | null}
     *
     * @private
     */
    this.currentChapter = null;

    /** @private */
    this.markers_ = new Markers();

    /**
     * @type {dlf.media.PlayerFrontend}
     *
     * @private
     */
    this.frontend = new ShakaFrontend(this.env, this.eventMgr_, this.player, this.video);

    /**
     * @type {HTMLElement | null}
     *
     * @protected
     */
    this.playerView = null;

    /** @protected */
    this.autoplay_ = false;

    /**
     * @type {dlf.media.PlayerMode | 'auto'}
     *
     * @private
     */
    this.mode = 'auto';

    /** @protected */
    this.hasBeenConnected_ = false;

    this.__dlfRegisterEvents();

    /**
     * The actions of the player. This is typed in a way that includes additions
     * made by overriding {@link getActions}.
     *
     * @type {Readonly<ReturnType<this['getActions']>>}
     *
     * @protected
     */
    // @ts-expect-error
    this.actions = this.getActions();
  }

  // TODO: Rethink
  getEnv() {
    return this.env;
  }

  getMarkers() {
    return this.markers_;
  }

  /**
   * @protected
   */
  connectedCallback() {
    if (this.hasBeenConnected_) {
      return;
    }

    this.hasBeenConnected_ = true;

    const config = this.getConfig();
    this.env.setLang(config.lang);

    const autoplay = this.getAttribute('autoplay');
    this.autoplay_ = autoplay !== null && autoplay !== "false";

    this.timeRange = this.getTimeRange();

    const sharedTimeRange = this.getSharedTimeRange();
    if (sharedTimeRange !== null) {
      this.markers_.add({
        id: 'dlf.segment_shared',
        startTime: sharedTimeRange.startTime,
        endTime: sharedTimeRange.endTime ?? undefined,
        labelText: this.env.t('share.shared_timecode'),
        editable: false,
      });
    }

    const playerViewId = this.getAttribute('player-view');
    if (playerViewId !== null) {
      this.playerView = document.getElementById(playerViewId);
    }

    this.configureFrontend(config);

    // In `connectedCallback`, the DOM children may not yet be available.
    // Wait for DOM being parsed before loading sources.
    setTimeout(() => {
      this.loadSources();
      this.parseChapters();
    });

    this.appendChild(this.frontend.domElement);
    this.frontend.domElement.className += ` ${this.className}`;
  }

  /**
   * Remove player from DOM, destroy the Shaka player instance and deregister
   * event handlers. If wanted, this must be called manually; it is not
   * automatically called in `disconnectedCallback`, because, for example, that
   * is also called when the DOM node is merely moved to another container.
   */
  destroy() {
    this.eventMgr_.removeAll();
    this.player.destroy();
    this.frontend.destroy();
    this.remove();
  }

  /**
   * @protected
   * @param {dlf.media.PlayerConfig} config
   */
  configureFrontend(config) {
    const controlElements = Array.from(this.querySelectorAll('dlf-media-controls *'))
      .filter(/** @type {(el: Element) => el is HTMLElement} */(
        el => el instanceof HTMLElement
      ));

    const mode = this.getAttribute('mode');
    let initialMode = undefined;
    if (mode === 'auto') {
      const fallbackMode = this.getAttribute('mode-fallback');
      if (isPlayerMode(fallbackMode)) {
        initialMode = fallbackMode;
      }
      this.mode = mode;
    } else if (isPlayerMode(mode)) {
      this.mode = initialMode = mode;
    }

    this.frontend.updatePlayerProperties({
      locale: config.lang.twoLetterIsoCode,
      mode: initialMode,
      controlElements,
      actions: this.actions,
      playerView: this.playerView,
    });

    const posterUrl = this.getAttribute('poster');
    if (posterUrl !== null) {
      this.frontend.updateMediaProperties({
        poster: posterUrl,
      });
    }
  }

  /**
   * @protected
   * @returns {dlf.media.PlayerConfig}
   */
  getConfig() {
    let config = this.config;

    if (config === null) {
      const configVar = this.getAttribute('config');

      if (configVar) {
        config = /** @type {any} */(window[/** @type {any} */(configVar)]);
      } else {
        config = {
          lang: {
            locale: 'en_US.UTF8',
            twoLetterIsoCode: 'en',
            phrases: {},
          },
        };
      }

      this.config = config;
    }

    // @ts-expect-error TODO: Why doesn't TypeScript recognize this?
    return config;
  }

  /**
   * Get default constant/configuration values for the player. This may be
   * extended in a child class.
   */
  constantDefaults() {
    return {
      prevChapterTolerance: 5,
      volumeStep: 0.05,
      seekStep: 5,
      trickPlayFactor: 4,
      forceLandscapeOnFullscreen: true,
    };
  }

  /**
   * Get actions of the player that can be used in keybindings.
   *
   * To add actions in a child class, override this method and return an object
   * that extends the result of this method:
   *
   * ```js
   * getActions() {
   *   return {
   *     ...super.getActions(),
   *     // your actions here
   *   };
   * }
   * ```
   */
  getActions() {
    return {
      'fullscreen.toggle': action({
        isAvailable: () => {
          return checkFullscreenEnabled();
        },
        execute: () => {
          this.frontend.seekBar?.endSeek();
          this.toggleFullScreen();
        },
      }),
      'playback.toggle': action(() => {
        if (this.video.paused) {
          this.video.play();
        } else {
          this.video.pause();
        }
      }),
      'playback.volume.mute.toggle': action(() => {
        this.video.muted = !this.video.muted;
      }),
      'playback.volume.inc': action(() => {
        this.volume = this.volume + this.constants.volumeStep;
      }),
      'playback.volume.dec': action(() => {
        this.volume = this.volume - this.constants.volumeStep;
      }),
      'playback.captions.toggle': action({
        isAvailable: () => {
          return this.player.getTextTracks().length > 0;
        },
        execute: () => {
          this.showCaptions = !this.showCaptions;
        },
      }),
      'navigate.rewind': action(() => {
        this.skipSeconds(-this.constants.seekStep);
      }),
      'navigate.seek': action(() => {
        this.skipSeconds(+this.constants.seekStep);
      }),
      'navigate.continuous-rewind': action(() => {
        this.ensureTrickPlay(-this.constants.trickPlayFactor);
      }),
      'navigate.continuous-seek': action(() => {
        this.ensureTrickPlay(this.constants.trickPlayFactor);
      }),
      'navigate.chapter.prev': action(() => {
        this.prevChapter();
      }),
      'navigate.chapter.next': action(() => {
        this.nextChapter();
      }),
      'navigate.frame.prev': action({
        isAvailable: () => {
          return this.fps !== null;
        },
        execute: () => {
          this.fps?.vifa.seekBackward(1);
          this.frontend.afterManualSeek();
        },
      }),
      'navigate.frame.next': action(({
        isAvailable: () => {
          return this.fps !== null;
        },
        execute: () => {
          this.fps?.vifa.seekForward(1);
          this.frontend.afterManualSeek();
        },
      })),
      'navigate.position.percental': action((kb, keyIndex) => {
        if (kb === undefined || keyIndex === undefined) {
          return;
        }

        if (0 <= keyIndex && keyIndex < kb.keys.length) {
          // Implies kb.keys.length > 0

          const relative = keyIndex / kb.keys.length;
          const absolute = relative * this.video.duration;

          this.seekTo(absolute);
        }
      }),
      'navigate.thumbnails.snap': action({
        isAvailable: () => {
          return (
            this.variantGroups !== null
            && this.variantGroups.findThumbnailTracks().length > 0
          );
        },
        execute: (_kb, _keyIndex, mode) => {
          this.frontend.seekBar?.setThumbnailSnap(mode === 'down');
        },
      }),
      'sound_tools.mode.audio': action({
        execute: () => {
          this.ui.updatePlayerProperties({ mode: 'audio' });
        },
      }),
      'sound_tools.mode.video': action({
        isAvailable: () => {
          return !this.player.isAudioOnly();
        },
        execute: () => {
          this.ui.updatePlayerProperties({ mode: 'video' });
          this.setToolActive(this.getToolboxIds().videomediaplayer);
        },
      }),
      'sound_tools.panel.audiolabelimage': action({
        isAvailable: () => this.checkForAudioLabel(),
        execute: () => {
          this.ui.updatePlayerProperties({ mode: 'audio' });
          requestAnimationFrame(() => this.setVisiblePanel('audiolabelimage'));
        },
      }),
      'sound_tools.panel.equalizer': action(() => {
        this.ui.updatePlayerProperties({ mode: 'audio' });
        requestAnimationFrame(() => this.setVisiblePanel('equalizer'));
      }),
      'sound_tools.panel.markertable': action(() => {
        this.ui.updatePlayerProperties({ mode: 'audio' });
        requestAnimationFrame(() => this.setVisiblePanel('markertable'));
      }),
      'sound_tools.segments.add': action({
        execute: () => {
          this.markers_.add({
            startTime: this.displayTime,
          });
        },
      }),
      'sound_tools.segments.close': action({
        execute: () => {
          const activeSegment = this.markers_.activeSegment;
          const endTime = this.displayTime;
          if (activeSegment !== null && activeSegment.startTime < endTime) {
            this.markers_.update({
              id: activeSegment.id,
              endTime,
            })
          }
        },
      }),
    };
  }

  /**
   * Add player action that can be triggered from keybindings and control buttons.
   *
   * See {@link getActions} and the main documentation on extending the player.
   *
   * @param {Record<string, dlf.media.PlayerAction>} actions
   */
  addActions(actions) {
    Object.assign(this.actions, actions);
  }

  /**
   * Central definition of toolbox IDs used by the Toolbox Fluid Template.
   * @returns {dlf.media.ToolboxIdMapStrict}
   */
  getToolboxIds() {
    /** @type {NodeListOf<HTMLElement>} */
    const items = document.querySelectorAll('[data-tools-audiovideo][id]');

    /** @type {dlf.media.ToolboxIdMap} */
    const map = {};

    items.forEach(li => {
        const tool = li.dataset.toolsAudiovideo;
        if (tool) {
            map[tool] = li.id;
        }
    });

    return map;
  }

  /**
   * Return root/li/anchor nodes for a given toolbox id, or null if not found.
   * @param {string | undefined} id
   * @returns {{root: Element, li: Element|null, anchor: HTMLAnchorElement|null}|null}
   */
  getToolNodes(id) {
    if (!id) return null;
    const el = document.getElementById(id);
    if (!el) return null;
    const li = el.tagName.toLowerCase() === 'li' ? el : el.closest('li');
    const anchor = /** @type {HTMLAnchorElement|null} */ (el.querySelector('a') || (el.tagName.toLowerCase() === 'a' ? el : null));
    return { root: el, li, anchor };
  }

  /**
   * Remove active classes from a single toolbox item.
   * @param {string | undefined} id
   */
  unsetToolActive(id) {
    if (!id) return;
    const t = this.getToolNodes(id);
    if (!t) return;
    t.root.classList.remove('active');
    if (t.li) t.li.classList.remove('active');
    if (t.anchor) t.anchor.classList.remove('active');
  }

  /**
   * Remove active classes from all known tool elements.
   */
  clearAllToolActive() {
    const ids = Object.values(this.getToolboxIds());
    ids.forEach(id => this.unsetToolActive(id));
  }

  /**
   * Mark a particular toolbox item active (and clear others).
   * @param {string | undefined} id
   */
  setToolActive(id) {
    if (!id) return;
    this.clearAllToolActive();
    const t = this.getToolNodes(id);
    if (!t) return;
    if (t.li) t.li.classList.add('active');
    if (t.anchor) t.anchor.classList.add('active');
    t.root.classList.add('active');
  }

  /**
   * Show panel element (make visible).
   * @param {Element} p
   */
  showPanel(p) {
    p.removeAttribute('hidden');
    if (p instanceof HTMLElement) {
      // Force reflow so transition starts
      // eslint-disable-next-line no-unused-expressions
      p.offsetHeight;
    }
    p.classList.add('visible');
  }

  /**
   * Hide panel element with transition and fallback timeout.
   * @param {Element} p
   * @param {number} [fallbackMs=300]
   */
  hidePanelWithTransition(p, fallbackMs = 300) {
    if (!p.classList.contains('visible')) {
      p.setAttribute('hidden', '');
      return;
    }

    p.classList.remove('visible');

    const onTransitionEnd = /** @type {(ev: Event) => void} */ ((ev) => {
      const tev = /** @type {TransitionEvent} */ (ev);
      if (tev && tev.target !== p) return;
      p.setAttribute('hidden', '');
      p.removeEventListener('transitionend', onTransitionEnd);
    });

    p.addEventListener('transitionend', onTransitionEnd);

    setTimeout(() => {
      if (!p.classList.contains('visible')) {
        p.setAttribute('hidden', '');
        p.removeEventListener('transitionend', onTransitionEnd);
      }
    }, fallbackMs);
  }

  /**
   * Show the requested panel and hide others with transition.
   * @param {dlf.media.ToolboxTool} name
   */
  setVisiblePanel(name) {
    const root = document.getElementById('combined-container');
    if (!root) return;

    const panels = root.querySelectorAll('[data-panel]');
    panels.forEach(p => {
      const pName = p.getAttribute('data-panel');
      if (pName === name) {
        this.showPanel(p);
      } else {
        this.hidePanelWithTransition(p);
      }
    });

    const toolboxButtonId = this.getToolboxIds();
    const activeToolId = toolboxButtonId[name] ?? null;
    if (activeToolId) {
      this.setToolActive(activeToolId);
    } else {
      this.clearAllToolActive();
    }
  }

  /**
   * Check if toolbox item exists.
   * @param {dlf.media.ToolboxTool} toolName
   * @returns {boolean}
   */
  hasTool(toolName) {
    const tools = this.getToolboxIds();
    return Boolean(tools[toolName]);
  }

  /**
   * Check if audioLabelImage exists (Toolbox-Button or Panel)
   * @returns {boolean}
   */
  checkForAudioLabel() {
    return Boolean(
      this.hasTool("audiolabelimage")
      || document.querySelector('[data-panel="audiolabelimage"]')
    );
  }

  /**
   * Decide which panel/tool to show/activate by default.
   * - audio mode: prefer audiolabelimage if present, otherwise equalizer
   * - video mode: activate videomediaplayer button
   */
  setDefaultPanel() {
    // @ts-ignore(TS2339)
    const mode = this.ui.playerProperties?.mode;

    if (mode === 'audio') {
      if (this.checkForAudioLabel()) {
        this.setVisiblePanel('audiolabelimage');
      } else {
        this.setVisiblePanel('equalizer');
      }
      return;
    }

    // video mode: do not show audio panels, mark video tool active
    if (mode === 'video') {
      this.setToolActive(this.getToolboxIds().videomediaplayer);
      return;
    }
  }

  /**
   * Register toolbox click handlers and sync active classes.
   */
  registerToolboxHandlers() {
    const toolEntries = Object.entries(this.getToolboxIds());

    /**
     * @param {{root: Element, li: Element|null, anchor: HTMLAnchorElement|null}|null} tool
     * @param {string} panelName
     */
    const makeHandler = (tool, panelName) => {
      if (!tool || !tool.root) return;
      const clickable = tool.anchor || tool.root;

      /** @param {Event} e */
      const onClick = (e) => {
        e.preventDefault();

        // Map panel name to the corresponding player action.
        const actionName = (panelName === 'videomediaplayer')
          ? 'sound_tools.mode.video'
          : `sound_tools.panel.${panelName}`;

        const act = /** @type {dlf.media.PlayerAction|undefined} */ (/** @type {any} */ (this.actions)[actionName]);
        if (!act) return;

        // Only execute when available
        if (typeof act.isAvailable === 'function' && !act.isAvailable()) {
          return;
        }

        act.execute();
      };

      clickable.addEventListener('click', onClick);
    };

    // register handlers for all tools
    toolEntries.forEach(([panelName, id]) => {
      const tool = this.getToolNodes(id);
      makeHandler(tool, panelName);
    });

    // Choose default panel and active tool according to current mode/availability
    this.setDefaultPanel();
  }

  /**
   * Returns the explicitly shared time range.
   *
   * @protected
   * @returns {dlf.media.TimeRange | null}
   */
  getSharedTimeRange() {
    return null;
  }

  /**
   * Determines time range from user settings. Returns `null` if no such setting
   * is made, which a child class may take as a hint to use another value.
   *
   * @protected
   * @returns {dlf.media.TimeRange | null}
   */
  getTimeRange() {
    return this.parseTimeRange(
      this.getAttribute('start'),
      this.getAttribute('end')
    );
  }

  /**
   *
   * @protected
   * @param {string | null | undefined} start
   * @param {string | null | undefined} end
   * @returns {dlf.media.TimeRange | null}
   */
  parseTimeRange(start, end) {
    // Also ignore empty start value to simplify HTML template
    if (!start) {
      return null;
    }

    const startTime = parseFloat(start);
    // Also excludes NaN
    if (!(startTime >= 0)) {
      return null;
    }

    let endTime = end ? parseFloat(end) : null;
    if (endTime !== null && !(endTime >= startTime)) {
      endTime = null;
    }

    return {
      startTime,
      endTime,
    }
  }

  /**
   * @private
   */
  __dlfRegisterEvents() {
    this.eventMgr_.record(() => {
      window.addEventListener('DOMContentLoaded', this.dlf.handlers.onDomContentLoaded);

      this.player.addEventListener('error', this.dlf.handlers.onPlayerErrorEvent);
      this.player.addEventListener('adaptation', this.dlf.handlers.onTrackChange);
      this.player.addEventListener('variantchanged', this.dlf.handlers.onTrackChange);

      this.video.addEventListener('play', this.dlf.handlers.onPlay);
    });

    /** @private */
    this.tickInterval = setInterval(this.dlf.handlers.onTick, 50);

    this.registerGestures();
  }

  /**
   * @private
   */
  registerGestures() {
    const g = this.frontend.gestures;
    if (g === null) {
      return;
    }

    g.on('gesture', (e) => {
      switch (e.type) {
        case 'tapup':
          if (e.event.pointerType === 'mouse') {
            if (e.tapCount <= 2) {
              this.actions['playback.toggle'].execute();
            }

            if (e.tapCount === 2) {
              this.actions['fullscreen.toggle'].execute();
            }
          } else if (e.tapCount >= 2) {
            if (e.position.x < 1 / 3) {
              this.actions['navigate.rewind'].execute();
            } else if (e.position.x > 2 / 3) {
              this.actions['navigate.seek'].execute();
            } else if (e.tapCount === 2 && !this.env.isInFullScreen()) {
              this.actions['fullscreen.toggle'].execute();
            }
          }
          break;

        case 'hold':
          if (e.tapCount === 1) {
            // TODO: Somehow extract an action "navigate.relative-seek"? How to pass clientX?
            this.frontend.seekBar?.thumbnailPreview?.beginChange(e.event.clientX);
          } else if (e.tapCount >= 2) {
            if (e.position.x < 1 / 3) {
              this.actions['navigate.continuous-rewind'].execute();
            } else if (e.position.x > 2 / 3) {
              this.actions['navigate.continuous-seek'].execute();
            }
          }
          break;

        case 'swipe':
          // "Natural" swiping
          if (e.direction === 'east') {
            this.actions['navigate.rewind'].execute();
          } else if (e.direction === 'west') {
            this.actions['navigate.seek'].execute();
          }
          break;
      }
    });

    g.on('release', () => {
      this.frontend.seekBar?.endSeek();
      this.cancelTrickPlay();
    });
  }

  /**
   * @returns {dlf.media.PlayerFrontend}
   */
  get ui() {
    return this.frontend;
  }

  /**
   * Determines whether or not the player supports playback of videos in the
   * given mime type.
   *
   * @private
   * @param {string} mimeType
   * @returns {boolean}
   */
  supportsMimeType(mimeType) {
    switch (mimeType) {
      case 'application/dash+xml':
      case 'application/x-mpegurl':
      case 'application/vnd.apple.mpegurl':
        return (
          this.env.supportsMediaSource()
          || this.env.supportsVideoMime(mimeType)
        );

      default:
        return this.env.supportsVideoMime(mimeType);
    }
  }

  loadSources() {
    /** @type {dlf.media.Source[]} */
    const sources = [];

    this.querySelectorAll('source').forEach((el) => {
      if (!el.closest('.shaka-video-container')) {
        const url = el.getAttribute("src");
        const mimeType = el.getAttribute("type");

        if (!url || !mimeType) {
          console.warn('Ignoring <source> that does not specify URL or MIME type');
          return;
        }

        /** @type {dlf.media.Source['frameRate']} */
        let frameRate = null;
        const attrFps = el.getAttribute("data-fps");
        if (attrFps !== null) {
          const fps = parseFloat(attrFps);
          if (fps > 0) {
            // Also excludes empty "data-fps" or NaN
            frameRate = fps;
          }
        }

        const fileId = el.getAttribute("data-fileid");

        sources.push({ url, mimeType, frameRate, fileId });
      }
    });

    this.loadOneOf(sources);
  }

  /**
   * Try loading {@link sources} one after the other until one works.
   *
   * @param {dlf.media.Source[]} sources
   */
  async loadOneOf(sources) {
    if (sources.length === 0) {
      this.frontend.updatePlayerProperties({
        error: 'error.no-media-source',
      });
      return false;
    }

    let sawUnsupportedMime = false;

    // Try loading video until one of the sources works.
    for (const source of sources) {
      if (!this.supportsMimeType(source.mimeType)) {
        sawUnsupportedMime = true;
        continue;
      }

      try {
        await this.loadManifest(source);
        this.frontend.updatePlayerProperties({
          error: null,
          mode: this.mode === 'auto'
            ? (this.player.isAudioOnly() ? 'audio' : 'video')
            : undefined,
        });
        this.loaded();
        return true;
      } catch (e) {
        console.error(e);
      }
    }

    this.frontend.updatePlayerProperties({
      error: sawUnsupportedMime
        ? 'error.playback-not-supported'
        : 'error.load-failed',
    });
    return false;
  }

  /**
   *
   * @private
   * @param {dlf.media.Source} videoSource
   */
  async loadManifest(videoSource) {
    const startTime = this.timeRange?.startTime ?? null;
    await this.player.load(videoSource.url, startTime, videoSource.mimeType);
    this.currentSource = videoSource;

    this.variantGroups = new VariantGroups(this.player);

    this.variantGroups.selectGroupWithPrimary()
      || this.variantGroups.selectGroupByRole("main")
      || this.variantGroups.selectGroupByIndex(0);

    this.frontend.updateMediaProperties({
      variantGroups: this.variantGroups,
      chapters: this.chaptersInFile,
    });

    this.updateFrameRate();
  }

  /**
   * @protected
   */
  onDomContentLoaded() {
    // Override in child

    // Register toolbox handlers and pick default panel
    this.registerToolboxHandlers();
  }

  onTick() {
    const curChapter = this.chaptersInFile.timeToChapter(this.video.currentTime) ?? null;
    if (curChapter !== this.currentChapter) {
      const prevChapter = this.currentChapter;
      this.currentChapter = curChapter;
      /** @type {dlf.media.ChapterChangeEvent} */
      const event = new CustomEvent('chapterchange', {
        detail: {
          curChapter,
          prevChapter,
        },
      });
      this.dispatchEvent(event);
    }

    // Pauses playback when the video reaches the active segment’s end.
    this.stopActiveSegment();
  }

  onTrackChange() {
    this.updateFrameRate();
  }

  /**
   * Try to determine the current FPS rate and tell the frontend about it.
   *
   * @protected
   */
  updateFrameRate() {
    const fps = (
      this.variantGroups?.findActiveTrack()?.frameRate
      ?? this.currentSource?.frameRate
      ?? null
    );

    if (fps === null) {
      this.fps = null;
    } else if (this.fps === null || fps !== this.fps.rate) {
      this.fps = {
        rate: fps,
        vifa: new FrameStepper({
          id: this.video.id,
          frameRate: fps,
        }),
      };
    }

    this.frontend.updateMediaProperties({
      fps: this.fps,
    });
  }

  onPlay() {
    this.videoPausedOn = null;

    // Deactivates the segment if playback passes its end time.
    this.deactivateActiveSegment();
  }

  /**
   * Override in child class.
   */
  async toggleFullScreen() {
    // We use this instead of Shaka's toggleFullScreen so that we don't need to
    // append the app elements (modals) to the player container.
    this.env.toggleFullScreen(this.playerView ?? this.ui.domElement,
      this.constants.forceLandscapeOnFullscreen);
  }

  /**
   * Build list of chapters from `<dlf-chapter>` child tags.
   *
   * @private
   */
  parseChapters() {
    /** @type {dlf.media.Chapter[]} */
    const chapters = [];

    this.querySelectorAll('dlf-chapter').forEach((el) => {
      const title = el.getAttribute('title');
      const timecode = Number(el.getAttribute('timecode'));

      if (!title || !(timecode >= 0)) {
        console.warn('Ignoring invalid <dlf-chapter>');
        return;
      }

      /** @type {string[]} */
      let fileIds = [];
      const attrFileIds = el.getAttribute('fileids');
      if (attrFileIds !== null) {
        fileIds = attrFileIds.split(',');
      }

      let pageNo = null;
      const attrPageNo = el.getAttribute('pageNo');
      if (attrPageNo !== null) {
        pageNo = parseInt(attrPageNo, 10);
      }

      chapters.push({ title, timecode, fileIds, pageNo });
    });

    this.setChapters(new Chapters(chapters));
  }

  /**
   * All chapters contained in the media document.
   */
  get chapters() {
    return this.chapters_;
  }

  /**
   * Chapters contained in current file.
   */
  get chaptersInFile() {
    return this.chapters_.filter(ch => this.isChapterInFile(ch));
  }

  /**
   *
   * @param {dlf.media.Chapter} chapter
   */
  isChapterInFile(chapter) {
    return (
      this.currentSource === null
      || this.currentSource.fileId === null
      || chapter.fileIds.includes(this.currentSource.fileId)
    );
  }

  /**
   *
   * @param {Chapters} chapters
   */
  setChapters(chapters) {
    this.chapters_ = chapters;
    this.frontend.updateMediaProperties({
      chapters: this.chaptersInFile,
    });
  }

  loaded() {
    if (this.autoplay_) {
      this.video.play();
    }
  }

  get hasVideo() {
    return this.currentSource !== null;
  }

  /**
   *
   * @returns {dlf.media.Chapter | undefined}
   */
  getCurrentChapter() {
    return this.timeToChapter(this.video.currentTime);
  }

  /**
   *
   * @param {number} timecode
   * @returns {dlf.media.Chapter | undefined}
   */
  timeToChapter(timecode) {
    return this.chaptersInFile.timeToChapter(timecode);
  }

  /**
   * @returns {HTMLVideoElement}
   */
  get media() {
    return this.video;
  }

  /**
   * Whether enough data is available for the current playback position
   * (checks `readyState`).
   *
   * @returns {boolean}
   */
  get hasCurrentData() {
    return this.video.readyState >= 2;
  }

  get showCaptions() {
    return this.player.isTextTrackVisible()
  }

  set showCaptions(value) {
    this.player.setTextTrackVisibility(value);
  }

  isAudioOnly() {
    return this.player.isAudioOnly();
  }

  /**
   * Volume in range [0, 1]. Out-of-bounds values are clamped when set.
   *
   * @type {number}
   */
  get volume() {
    return this.video.volume;
  }

  set volume(value) {
    this.video.volume = clamp(value, [0, 1]);
  }

  /**
   * @type {number}
   */
  get displayTime() {
    // Adopted from "getDisplayTime" in "shaka.ui.Controls"
    return this.frontend.seekBar?.getValue() ?? this.video.currentTime;
  }

  /**
   * Pause playback on the given {@link obj}. See {@link resumeOn}.
   *
   * For example, this may be used to pause the video on opening a modal and
   * resume it when the modal is closed.
   *
   * @param {any} obj
   */
  pauseOn(obj) {
    if (this.videoPausedOn === null && !this.video.paused) {
      this.videoPausedOn = obj;
      this.video.pause();
    }
  }

  /**
   * If the video is currently paused because of calling {@link pauseOn} on
   * {@link obj}, resume the video.
   *
   * @param {any} obj
   */
  resumeOn(obj) {
    if (this.videoPausedOn === obj) {
      this.video.play();
    }
  }

  /**
   *
   * @returns {number | null}
   */
  getFps() {
    return this.fps?.rate ?? null;
  }

  /**
   * Seek to the specified {@link position} and mark this as a manual seek.
   *
   * @param {number | dlf.media.Chapter} position Timecode (in seconds) or chapter
   * @returns {boolean} Whether or not seeking has been possible
   */
  seekTo(position) {
    if (typeof position === 'number') {
      this.seekToTime(position);
      return true;
    } else if (typeof position.timecode === 'number') {
      return this.seekToChapter(position);
    } else {
      return false;
    }
  }

  /**
   *
   * @param {number} timecode
   */
  seekToTime(timecode) {
    this.video.currentTime = timecode;
    this.frontend.afterManualSeek();
  }

  /**
   *
   * @param {dlf.media.Chapter} chapter
   * @returns {boolean} Whether or not seeking to the chapter has been possible
   */
  seekToChapter(chapter) {
    if (this.isChapterInFile(chapter)) {
      this.seekToTime(chapter.timecode);
      return true;
    }

    return false;
  }

  /**
   *
   * @param {number} delta
   */
  skipSeconds(delta) {
    // TODO: Consider end of video
    this.seekTo(this.video.currentTime + delta);
  }

  /**
   * Within configured number of seconds of a chapter, jump to the start of the
   * previous chapter. After that, jump to the start of the current chapter. As
   * a fallback, jump to the start of the video.
   */
  prevChapter() {
    const tolerance = this.constants.prevChapterTolerance;
    const prev = this.timeToChapter(this.video.currentTime - tolerance);
    this.seekTo(prev ?? 0);
  }

  /**
   * Jumps to the start of the next chapter. If the last chapter is currently
   * being played, this is a no-op.
   */
  nextChapter() {
    const cur = this.getCurrentChapter();
    if (cur) {
      const next = this.chaptersInFile.advance(cur, +1);

      if (next) {
        this.seekTo(next);
      }
    }
  }

  /**
   * Enables trick mode at the given {@link rate}, unless the player already
   * is at that rate.
   *
   * @param {number} rate
   */
  ensureTrickPlay(rate) {
    const currentRate = this.player.getPlaybackRate();
    if (currentRate !== rate) {
      const previousRate = this.temporaryTrickPlay?.rate === currentRate
        ? this.temporaryTrickPlay.previousRate
        : currentRate;

      this.player.trickPlay(rate);
      this.temporaryTrickPlay = { rate, previousRate };
    }
  }

  cancelTrickPlay() {
    if (this.temporaryTrickPlay === null) {
      return false;
    }

    if (this.player.getPlaybackRate() !== this.temporaryTrickPlay.rate) {
      this.temporaryTrickPlay = null;
      return false;
    }

    // This may throw, in particular, if Shaka's play rate controller is not yet
    // initialized (because the video is not yet loaded).
    try {
      if (this.temporaryTrickPlay.previousRate === this.video.defaultPlaybackRate) {
        this.player.cancelTrickPlay();
      } else {
        // Keep the selected speed without switching to trick-play media tracks.
        this.player.trickPlay(this.temporaryTrickPlay.previousRate, false);
      }

      this.temporaryTrickPlay = null;
      return true;
    } catch (e) {
      return false;
    }
  }

  /**
   *
   * @param {Event} event
   */
  onPlayerErrorEvent(event) {
    if (event instanceof CustomEvent) {
      // TODO: Propagate to user
      const error = event.detail;
      console.error('Error from Shaka player', error.code, error);
    }
  }

  /**
   * Returns the active segment if it exists and has a valid endTime.
   *
   * @typedef {import('./Markers.js').Segment & { endTime: number }} SegmentWithEnd
   *
   * @returns {SegmentWithEnd | null}
   *
   * @private
   */
  getValidActiveSegment() {
    const activeSegment = this.markers_.activeSegment;
    if (activeSegment === null || typeof activeSegment.endTime !== 'number') {
      return null;
    }
    return /** @type {SegmentWithEnd} */ (activeSegment);
  }

  /**
   * Checks whether the active segment has reached or passed its end time and deactivates it.
   *
   * @returns {boolean}
   *
   * @private
   */
  deactivateActiveSegment() {
    const activeSegment = this.getValidActiveSegment();
    if (!activeSegment) return false;

    const eps = 0.05;

    if (Math.abs(this.video.currentTime - activeSegment.endTime) <= eps || this.video.currentTime >= activeSegment.endTime) {
      try {
        this.markers_.deactivateSegment();
      } catch (e) {
        console.debug('Could not deactivate segment after seek', e);
      }
    }

    return true;
  }

  /**
   * Checks whether playback has reached the active segment’s end time and pauses the video.
   *
   * @returns {boolean}
   *
   * @private
   */
  stopActiveSegment() {
    const activeSegment = this.getValidActiveSegment();
    if (!activeSegment) return false;

    if (!this.video.paused && this.video.currentTime >= activeSegment.endTime) {
      this.video.pause();
      try {
        this.video.currentTime = activeSegment.endTime;
      } catch (e) {
        console.debug('Could not set video.currentTime to segment end:', e);
      }
      return true;
    }

    return false;
  }
}

customElements.define('dlf-media', DlfMediaPlayer);
