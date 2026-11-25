/**
 * (c) Kitodo. Key to digital objects e.V. <contact@kitodo.org>
 *
 * This file is part of the Kitodo and TYPO3 projects.
 *
 * @license GNU General Public License version 3 or later.
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

/* global DlfAnnotationControl, dlfUtils, dlfViewerFullTextControl, dlfViewerFullTextDownloadControl, dlfViewerImageManipulationControl, dlfViewerOLStyles, ol */

/**
 * @typedef {object} LoadingIndicator
 * @property {(key: string, value: number, total: number) => void} progress
 * @property {(key: string) => void} indeterminate
 * @property {(key: string) => void} done
 */

/**
 * @typedef {{
 *  url: string;
 *  mimetype: string;
 * }} ResourceLocator
 *
 * @typedef {ResourceLocator} ImageDesc
 *
 * @typedef {ResourceLocator} FulltextDesc
 *
 * @typedef {ResourceLocator} ScoreDesc
 *
 * @typedef {ResourceLocator} MeasureDesc
 *
 * @typedef {{
 *  div: string;
 *  progressElementId?: string;
 *  images?: ImageDesc[] | [];
 *  fulltexts?: FulltextDesc[] | [];
 *  scores?: ScoreDesc[] | [];
 *  controls?: ('OverviewMap' | 'ZoomPanel')[];
 *  measureCoords?: MeasureDesc[] | [];
 *  measureIdToIndex?: MeasureDesc[] | [];
 * }} DlfViewerConfig
 */

/**
 * @class
 *
 * @param {DlfViewerConfig} settings
 *
 * @todo Trigger resize map event after fullscreen is toggled
 */
var dlfViewer = function (settings) {

    /**
     * The element id of the map container
     *
     * @type {string}
     *
     * @private
     */
    this.div = dlfUtils.exists(settings.div) ? settings.div : "tx-dlf-map";

    /**
     * @type {Record<'overview-map', string>}
     *
     * @private
     */
    this.dic = $.extend({
      'overview-map': 'Overview Map',
    }, dlfUtils.parseDataDic(document.getElementById(this.div)));

    /**
     * Openlayers map object
     *
     * @type {ol.Map|null}
     *
     * @private
     */
    this.map = null;

    /**
     * Contains image information (e.g. URL, width, height)
     *
     * @type {DlfViewerConfig['images']}
     *
     * @private
     */
    this.imageUrls = dlfUtils.exists(settings.images) ? settings.images : [];

    /**
     * Contains image information (e.g. URL, width, height)
     *
     * @type {Array.<{src: *, width: *, height: *}>}
     *
     * @private
     */
    this.images = [];

    /**
     * Score information (e.g. URL)
     *
     * @type {string}
     *
     * @private
     */
    this.score = dlfUtils.exists(settings.score['url']) ? settings.score['url'] : '';

    this.scoreMap = null;

    this.measureCoords = dlfUtils.exists(settings.measureCoords) ? settings.measureCoords : [];

    this.measureIdToIndex =  dlfUtils.exists(settings.measureIdToIndex) ? settings.measureIdToIndex : [];

    this.measureLayer = undefined;

    this.counter = dlfUtils.exists(settings.counter) ? settings.counter : 0;

    this.currentMeasureId = dlfUtils.exists(settings.currentMeasureId) ? settings.currentMeasureId : '';

    this.facsimileMeasureActive = null;
    this.facsimileMeasureHover = null;

    this.verovioMeasureActive = null;
    this.verovioMeasureHover = null;

    /**
     * Id of pagebeginning in score
     *
     * @type {string}
     *
     * @private
     */
    this.pagebeginning = dlfUtils.exists(settings.score['pagebeginning']) ? settings.score['pagebeginning'] : '';

    /**
     * The <progress> element for loading indicator.
     *
     * @type {LoadingIndicator}
     *
     * @private
     */
    this.loadingIndicator = this.makeLoadingIndicator(settings.progressElementId);

    /**
     * Fulltext information (e.g. URL)
     *
     * @type {Array.<string|?>}
     *
     * @private
     */
    this.fulltexts = dlfUtils.exists(settings.fulltexts) ? settings.fulltexts : [];

    /**
     * Loaded scores (as jQuery deferred object).
     *
     * @type {svg}
     *
     * @private
     */
    this.scoresLoaded_ = null;

    /**
     * Loaded fulltexts (as jQuery deferred object).
     *
     * @type {JQueryStatic.Deferred[]}
     *
     * @private
     */
    this.fulltextsLoaded_ = [];

    /**
     * IIIF annotation lists URLs for the current canvas
     *
     * @type {array.<string|?>}
     *
     * @private
     */
    this.annotationContainers = dlfUtils.exists(settings.annotationContainers) ? settings.annotationContainers : [];

    /**
     * @type {array.<number>}
     *
     * @private
     */
    this.highlightFields = [];

    /**
     * @type {object|undefined}
     *
     * @private
     */
    this.highlightFieldParams = undefined;

    /**
     * @type {string|undefined}
     *
     * @private
     */
     this.highlightWords = null;

    /**
     * @type {object|undefined}
     *
     * @private
     */
    this.imageManipulationControl = undefined;

    this.syncControl = undefined;
    /**
     * @type {object|undefined}
     *
     * @private
     */
    this.selection = undefined;

    /**
     * @type {object|undefined}
     *
     * @private
     */
    this.source = undefined;

    /**
     * @type {object|undefined}
     *
     * @private
     */
    this.selectionLayer = undefined;

    /**
     * @type {object|undefined}
     *
     * @private
     */
    this.draw = undefined;

    /**
     * @type {object|null}
     *
     * @private
     */
    this.source = null;

    /**
     * @type {object|null}
     *
     * @private
     */
    this.view = null;

    /**
     * @type {object|null}
     *
     * @private
     */
    this.ovView = null;

    /**
     * @type {boolean|false}
     *
     * @private
     */
    this.magnifierEnabled = false;

    /**
     * @type {object}
     *
     * @public
     */
     this.tk = null;

    /**
     * @type {boolean|false}
     *
     * @private
     */
    this.initMagnifier = false;

    /**
     *
     * @type {object|null}
     */
    this.view = null;

    /**
     * use internal proxy setting
     *
     * @type {boolean}
     *
     * @private
     */
    this.useInternalProxy = dlfUtils.exists(settings.useInternalProxy) ? settings.useInternalProxy : false;

    this.init(dlfUtils.exists(settings.controls) ? settings.controls : []);
};

/**
 *
 * @param {string|undefined} progressElementId
 * @returns {LoadingIndicator}
 */
dlfViewer.prototype.makeLoadingIndicator = function (progressElementId) {
    // Show progress bar only if total loading time is expected to be at least 1 second
    const MAX_SECONDS = 1;

    // Query progress element on demand because it may only become available at a later point (Zeitungsportal)
    return {
        startTime: null,
        values: {},
        finishedTotal: 0,
        update() {
            var progressElement = document.getElementById(progressElementId);
            if (!(progressElement instanceof HTMLProgressElement)) {
                return;
            }

            var downloads = Object.values(this.values);
            if (downloads.length === 0) {
                // Download has finished
                this.startTime = null;
                this.values = {};
                this.finishedTotal = 0;
                progressElement.classList.remove('loading');
                return;
            }

            var valueAbs = 0;
            var total = 0;
            downloads.forEach(function (entry) {
                valueAbs += entry.value;
                total += entry.total;
            });

            if (total === 0) {
                // All running downloads are indeterminate, so make progress bar indeterminate
                progressElement.removeAttribute('value');
                progressElement.classList.add('loading');
            } else {
                var valueRel = (valueAbs + this.finishedTotal) / (total + this.finishedTotal);
                progressElement.value = valueRel * progressElement.max;

                if (this.startTime === null) {
                    this.startTime = window.performance.now();
                } else {
                    const diffMs = window.performance.now() - this.startTime;
                    const expectedSeconds = (diffMs / 1000) / valueRel;
                    if (expectedSeconds > MAX_SECONDS) {
                        progressElement.classList.add('loading');
                    }
                }
            }
        },
        indeterminate(key) {
            this.progress(key, 0, 0);
        },
        progress(key, value, total) {
            this.values[key] = { value, total };
            this.update();
        },
        done(key) {
            if (this.values[key]) {
                this.finishedTotal += this.values[key].total;
                delete this.values[key];
                this.update();
            }
        },
    };
};

/**
 * Get number of shown pages. Typically 1 (single page) or 2 (double page mode).
 *
 * @returns {number}
 */
dlfViewer.prototype.countPages = function () {
    return this.imageUrls.length;
};

/**
 * Methods inits and binds the custom controls to the dlfViewer. Right now that are the
 * fulltext, score, and the image manipulation control
 */
dlfViewer.prototype.addCustomControls = function(image) {
    var fulltextControl = undefined,
        fulltextDownloadControl = undefined,
        annotationControl = undefined,
        imageManipulationControl = undefined;

    //
    // Annotation facsimile
    //
    // draw annotations
    var listItems = $('.annotation-list-item details');
    if (listItems.length > 0) {

        // add new layer for annotations
        if (!dlfUtils.exists(this.annotationLayer)) {
            this.annotationLayer = new ol.layer.Vector({
                'source': new ol.source.Vector(),
                'style': dlfViewerOLStyles.defaultStyle(),
                'id': 'annotationLayer'
            });
            this.map.addLayer(this.annotationLayer);
        }
        this.annotationLayer.getSource().clear();

        var map = this.map;
        var annotationLayer = this.annotationLayer;

        var i = 0, xLow = 0, xHigh = 0, yLow = 0, yHigh = 0;

        listItems.each(function(index) {
            var annotationId = $(this).data('annotation-id');
            var dataRanges = $(this).data('range-facsimile').split(";");

            $.each(dataRanges, function(key, value) {

                var splitValue = value.split(","),
                    x1 = splitValue[0],
                    y1 = splitValue[1],
                    x2 = splitValue[2],
                    y2 = splitValue[3],
                    coordinatesWithoutScale = [[[x1, -y1], [x2, -y1], [x2, -y2], [x1, -y2], [x1, -y1]]],
                    width = x1 - x2,
                    height = y1 - y2;

                var geometry = new ol.geom.Polygon(coordinatesWithoutScale);
                var feature = new ol.Feature(geometry);
                feature.setId(annotationId);
                feature.setProperties({
                    width,
                    height,
                    x1,
                    y1
                });
                annotationLayer.getSource().addFeature(feature);
            });

        });

        //
        // Annotation click event
        //
        let clicked = null;
        map.on('singleclick', function (evt) {
            if (clicked !== null) {
                $('[data-annotation-id="'+clicked.getId()+'"]').removeClass('active');
                $('[data-annotation-id="'+clicked.getId()+'"]').removeAttr('open');
                clicked.setStyle(undefined);
                clicked = null;
            }
            map.forEachFeatureAtPixel(evt.pixel, function(feature, layer) {
                if (feature !== null) {
                    feature.setStyle(dlfViewerOLStyles.selectStyle());
                    $('[data-annotation-id="'+feature.getId()+'"]').addClass('active');
                    $('[data-annotation-id="'+feature.getId()+'"]').attr('open', '');
                    clicked = feature;
                    return true;
                }
            });
        });

        let selected = null;
        map.on('pointermove', function (e) {
            if (selected !== null) {
                $('[data-annotation-id="'+selected.getId()+'"]').removeClass('hover')
                selected.setStyle(undefined);
                selected = null;

                if (clicked !== null) {
                    clicked.setStyle(dlfViewerOLStyles.selectStyle());
                }
            }

            map.forEachFeatureAtPixel(e.pixel, function (f) {
                selected = f;
                dlfViewerOLStyles.hoverStyle().getFill().setColor(f.get('COLOR') || '#eeeeee');
                $('[data-annotation-id="'+selected.getId()+'"]').addClass('hover');
                f.setStyle(dlfViewerOLStyles.hoverStyle());
                return true;
            });
        });

        //
        // Hover event on html annotation
        //
        $('[data-range-facsimile]').each(function(index) {
            $(this).on('mouseenter', function (evt) {
                var feature = annotationLayer.getSource().getFeatureById($(this).data('annotation-id'));
                if (feature !== null) {
                    selected = feature;
                    feature.setStyle(dlfViewerOLStyles.hoverStyle());
                }
            });
            $(this).on('mouseleave', function (evt) {
                var feature = annotationLayer.getSource().getFeatureById($(this).data('annotation-id'));
                if (feature !== null) {
                    selected = null;
                    feature.setStyle(dlfViewerOLStyles.defaultStyle());
                }
            });
        });
    }

    // Adds fulltext behavior and download only if there is fulltext available and no double page
    // behavior is active
    if (this.fulltextsLoaded_[0] !== undefined && this.images.length === 1) {
        fulltextControl = new dlfViewerFullTextControl(this.map);
        fulltextDownloadControl = new dlfViewerFullTextDownloadControl(this.map);

        this.fulltextsLoaded_[0]
            .then(function (fulltextData) {
                fulltextControl.loadFulltextData(fulltextData);
                fulltextDownloadControl.setFulltextData(fulltextData);
            })
            .catch(function () {
                fulltextControl.deactivate();
            });
    } else {
        $('#tx-dlf-tools-fulltext').remove();
    }

    if (this.scoresLoaded_ !== undefined && this.scoresLoaded_ !== null) {
        var context = this;
        const scoreControl = new dlfViewerScoreControl(this, this.pagebeginning, this.imageUrls.length);
        this.scoresLoaded_.then(function (scoreData) {
            scoreControl.loadScoreData(image, scoreData, context.tk);

            // Add synchronisation control
            context.syncControl = new dlfViewerSyncControl(context);
            context.syncControl.addSyncControl();

        }).catch(function () {
            scoreControl.deactivate();
        });

        //
        // Show measure boxes if coordinates are available
        //
        if (this.measureCoords) {
            // Add measure layer for facsimile
            if (!dlfUtils.exists(this.measureLayer)) {
                this.measureLayer = new ol.layer.Vector({
                    'source': new ol.source.Vector(),
                    'style': dlfViewerOLStyles.invisibleStyle,
                    'id': 'measureLayer'
                });
                this.map.addLayer(this.measureLayer);
            }
            this.measureLayer.getSource().clear();

            var map = this.map;
            var measureLayer = this.measureLayer;

            var i = 0, xLow = 0, xHigh = 0, yLow = 0, yHigh = 0;

            $.each(this.measureCoords, function(key, value) {
                var splitValue = value.split(","),
                    x1 = splitValue[0],
                    y1 = splitValue[1],
                    x2 = splitValue[2],
                    y2 = splitValue[3],
                    coordinatesWithoutScale = [[[x1, -y1], [x2, -y1], [x2, -y2], [x1, -y2], [x1, -y1]]],
                    width = x1 - x2,
                    height = y1 - y2;

                if (i === 0) {
                    xLow = x1;
                    yLow = y1;
                }
                xHigh = x2;
                yHigh = y2;

                var geometry = new ol.geom.Polygon(coordinatesWithoutScale);
                var feature = new ol.Feature(geometry);
                feature.setId(key);
                feature.setProperties({
                    width,
                    height,
                    x1,
                    y1
                });
                measureLayer.getSource().addFeature(feature);

                if (key === context.currentMeasureId) {
                    feature.setStyle(dlfViewerOLStyles.selectStyle());
                    context.facsimileMeasureActive = feature;
                }

                i++;

            });

            map.on('singleclick', function (evt) {
                if (context.facsimileMeasureActive !== null) {
                    context.facsimileMeasureActive.setStyle(undefined);
                    context.facsimileMeasureActive = null;
                }

                if (context.verovioMeasureActive !== null) {
                    context.verovioMeasureActive.removeClass('active');
                    context.verovioMeasureActive = null;
                }

                map.forEachFeatureAtPixel(evt.pixel, function(feature, layer) {
                    if (feature !== null) {
                        // show ajax spinner if exists
                        if ($('#overlay .ajax-spinner')) {
                            $('#overlay').fadeIn(300);
                        }

                        context.facsimileMeasureActive = feature;
                        context.verovioMeasureActive = $('#tx-dlf-score-'+context.counter+' #' + feature.getId() + ' rect').addClass('active');
                        if (context.measureIdToIndex[feature.getId()]) {
                            dlfUtils.appendUrlParameterAndReload('measure', context.measureIdToIndex[feature.getId()]);
                        }
                        return true;
                    }
                });
            });

            map.on('pointermove', function (e) {
                if (typeof context !== 'undefined' && context.facsimileMeasureHover !== null) {
                    context.facsimileMeasureHover.setStyle(undefined);
                    context.facsimileMeasureHover = null;
                    context.verovioMeasureHover.removeClass('hover');

                    if (context.facsimileMeasureActive !== null) {
                        context.facsimileMeasureActive.setStyle(dlfViewerOLStyles.selectStyle());
                    }
                }

                map.forEachFeatureAtPixel(e.pixel, function (f) {
                    context.facsimileMeasureHover = f;
                    dlfViewerOLStyles.hoverStyle().getFill().setColor(f.get('COLOR') || '#eeeeee');
                    f.setStyle(dlfViewerOLStyles.hoverStyle());

                    context.verovioMeasureHover = $('#tx-dlf-score-'+context.counter+' #' + context.facsimileMeasureHover.getId() + ' rect').addClass('hover');
                    return true;
                });
            });
        }

	} else {
		$('#tx-dlf-tools-score').remove();
	}


    if (this.annotationContainers[0] !== undefined && this.annotationContainers[0].annotationContainers !== undefined
        && this.annotationContainers[0].annotationContainers.length > 0 && this.images.length === 1) {
        // Adds annotation behavior only if there are annotations available and view is single page
        annotationControl = new DlfAnnotationControl(this.map, this.images[0], this.annotationContainers[0]);
        if (fulltextControl !== undefined) {
            $(fulltextControl).on("activate-fulltext", $.proxy(annotationControl.deactivate, annotationControl));
            $(annotationControl).on("activate-annotations", $.proxy(fulltextControl.deactivate, fulltextControl));
        }
    }
    else {
        $('#tx-dlf-tools-annotation').remove();
    }

    //
    // Add image manipulation tool if container is added.
    //
    if ($('#tx-dlf-tools-imagemanipulation').length > 0) {

        // Should be called if CORS is enabled
        imageManipulationControl = new dlfViewerImageManipulationControl({
            controlTarget: $('#tx-dlf-tools-imagemanipulation')[this.counter],
            map: this.map,
            counter: this.counter,
        });

        // Bind behavior of both together
        if (fulltextControl !== undefined) {
            $(imageManipulationControl).on("activate-imagemanipulation", $.proxy(fulltextControl.deactivate, fulltextControl));
            $(fulltextControl).on("activate-fulltext", $.proxy(imageManipulationControl.deactivate, imageManipulationControl));
        }
        if (annotationControl !== undefined) {
            $(imageManipulationControl).on("activate-imagemanipulation", $.proxy(annotationControl.deactivate, annotationControl));
            $(annotationControl).on("activate-annotations", $.proxy(imageManipulationControl.deactivate, imageManipulationControl));
        }

        // Set on object scope
        this.imageManipulationControl = imageManipulationControl;

    }

};

/**
 * Add highlight field
 *
 * @param {array.<number>} highlightField
 * @param {number} imageIndex
 * @param {number} width
 * @param {number} height
 * @returns {void}
 */
dlfViewer.prototype.addHighlightField = function(highlightField, imageIndex, width, height) {

    this.highlightFields.push(highlightField);

    this.highlightFieldParams = {
        index: imageIndex,
        width,
        height
    };

    if (this.map) {
        this.displayHighlightWord();
    }
};

/**
 * Creates OpenLayers controls
 *
 * @param {array.<string>} controlNames
 * @param {array.<ol.layer.Layer>} layers
 * @returns {array.<ol.control.Control>}
 *
 * @private
 */
dlfViewer.prototype.createControls_ = function(controlNames, layers) {
    var controls = [];

    for (var i in controlNames) {
        if (controlNames.hasOwnProperty(i)) {
            var control = this.createControl(controlNames[i], layers);
            if (control !== null) {
                controls.push(control);
            }
        }
    }

    return controls;
};

/**
 * Create OpenLayers control of the specified key.
 * If `null` is returned, the control is omitted.
 *
 * @param {string} controlName
 * @param {array.<ol.layer.Layer>} layers
 * @returns {ol.control.Control | null}
 *
 * @protected
 */
dlfViewer.prototype.createControl = function(controlName, layers) {
    switch (controlName) {
        case "OverviewMap": {
            var extent = ol.extent.createEmpty();
            for (let i = 0; i < this.images.length; i++) {
                ol.extent.extend(extent, [0, -this.images[i].height, this.images[i].width, 0]);
            }

            var ovExtent = ol.extent.buffer(
                extent,
                Math.max(ol.extent.getWidth(extent), ol.extent.getHeight(extent))
            );

            return new ol.control.OverviewMap({
                tipLabel: this.dic['overview-map'],
                layers: layers.map(dlfUtils.cloneOlLayer),
                view: new ol.View({
                    center: ol.extent.getCenter(extent),
                    extent: ovExtent,
                    projection: new ol.proj.Projection({
                        code: 'kitodo-image',
                        units: 'pixels',
                        extent: ovExtent
                    }),
                    showFullExtent: false
                })
            });
        }

        case "ZoomPanel":
            return new ol.control.Zoom();

        default:
            return null;
    }
};

/**
 * Forwards the search to dlfUtils.searchFeatureCollectionForWords
 *
 * @param {array.<ol.Feature>} stringFeatures - Array of features containing text information
 * @param {string} value - Search term
 * @returns {array.<ol.Feature>|undefined} Array of OpenLayers features containing found words
 *
 * @see dlfUtils.searchFeatureCollectionForWords
 */
dlfViewer.prototype.searchFeatures = function(stringFeatures, value) {
  return dlfUtils.searchFeatureCollectionForWords(stringFeatures, value);
};

/**
 * Displays highlight words
 *
 * @param {string} highlightWords
 */
dlfViewer.prototype.displayHighlightWord = function(highlightWords = null) {
    if(highlightWords != null) {
        this.highlightWords = highlightWords;
    }

    // extract highlighWords from URL
    if (this.highlightWords === null) {
        this.highlightWords = dlfUtils.getUrlParam('tx_dlf[highlight_word]');
    }

    if (!dlfUtils.exists(this.highlightLayer)) {

        this.highlightLayer = new ol.layer.Vector({
            'source': new ol.source.Vector(),
            'style': dlfViewerOLStyles.wordStyle
        });

        this.map.addLayer(this.highlightLayer);
    }

    // clear in case of old displays
    this.highlightLayer.getSource().clear();

    // check if highlight by coords should be activate
    if (this.highlightFields.length > 0) {
        // create features and scale it down
        for (var i = 0; i < this.highlightFields.length; i++) {

            var field = this.highlightFields[i],
              coordinates = [[
                  [field[0], field[1]],
                  [field[2], field[1]],
                  [field[2], field[3]],
                  [field[0], field[3]],
                  [field[0], field[1]],
              ]],
              offset = this.highlightFieldParams.index === 1 ? this.images[0].width : 0;
            var feature = dlfUtils.scaleToImageSize([new ol.Feature(new ol.geom.Polygon(coordinates))],
              this.images[this.highlightFieldParams.index],
              this.highlightFieldParams.width,
              this.highlightFieldParams.height,
              offset);

            // add feature to layer and map
            this.highlightLayer.getSource().addFeatures(feature);
        }
    }

    if (this.highlightWords !== null) {
        const self = this;
        const values = decodeURIComponent(this.highlightWords).split(';');

        $.when.apply($, this.fulltextsLoaded_)
            .done((fulltextData, fulltextDataImageTwo) => {
                const stringFeatures = [];

                [fulltextData, fulltextDataImageTwo].forEach(data => {
                    if (data !== undefined) {
                        Array.prototype.push.apply(stringFeatures, data.getStringFeatures());
                    }
                });

                values.forEach((value) => {
                    const features = this.searchFeatures(stringFeatures, value);
                    if (features !== undefined) {
                        for (let i = 0; i < features.length; i++) {
                            self.highlightLayer.getSource().addFeatures([features[i]]);
                        }
                    }
                });
            });
    };
};

/**
 * Start the init process of loading the map, etc.
 *
 * @param {array.<string>} controlNames
 *
 * @private
 */
dlfViewer.prototype.init = function(controlNames) {

    if (!dlfUtils.hasContent(this.imageUrls))
        throw new Error('Missing image source objects.');

    this.initLayer(this.imageUrls)
        .done($.proxy(function(layers){

            // Initiate loading fulltexts
            this.initLoadFulltexts();

          if (this.score !== '') {
            // Initiate loading scores
            this.initLoadScores(this.images[0]);
          }

            var controls = controlNames.length > 0 || controlNames[0] === ""
                ? this.createControls_(controlNames, layers)
                : [];
                //: [ new ol.control.MousePosition({
                //        coordinateFormat: ol.coordinate.createStringXY(4),
                //        undefinedHTML: '&nbsp;'
                //    })];
            this.view = dlfUtils.createOlView(this.images);
            // The map container normally gets its height from the theme CSS.
            // Without one (e.g. a fresh installation), it is 0 pixels tall
            // and OpenLayers renders nothing, so apply a fallback height.
            var mapContainer = document.getElementById(this.div);
            if (mapContainer && getComputedStyle(mapContainer).height === '0px') {
                mapContainer.style.height = '57em';
            }
            // create map
            this.map = new ol.Map({
                layers: layers,
                target: this.div,
                controls: controls,
                interactions: [
                    new ol.interaction.DragRotate(),
                    new ol.interaction.DragPan(),
                    new ol.interaction.DragZoom(),
                    new ol.interaction.PinchRotate(),
                    new ol.interaction.PinchZoom(),
                    new ol.interaction.MouseWheelZoom(),
                    new ol.interaction.KeyboardPan(),
                    new ol.interaction.KeyboardZoom(),
                    new ol.interaction.DragRotateAndZoom(),
                ],
                // necessary for proper working of the keyboard events
                keyboardEventTarget: document,
                view: this.view,
            });

            // Position image according to user preferences
            var lonCk = dlfUtils.getCookie("tx-dlf-pageview-centerLon"),
              latCk = dlfUtils.getCookie("tx-dlf-pageview-centerLat"),
              zoomCk = dlfUtils.getCookie("tx-dlf-pageview-zoomLevel");
            if (!dlfUtils.isMultiViewEmbedded() && !dlfUtils.isNullEmptyUndefinedOrNoNumber(lonCk) && !dlfUtils.isNullEmptyUndefinedOrNoNumber(latCk) && !dlfUtils.isNullEmptyUndefinedOrNoNumber(zoomCk)) {
                var lon = Number(lonCk),
                  lat = Number(latCk),
                  zoom = Number(zoomCk);

                // make sure, zoom center is on viewport
                var center = this.map.getView().getCenter();
                if ((lon < (2.2 * center[0])) && (lat < (-0.2 * center[1])) && (lat > (2.2 * center[1]))) {
                    this.map.zoomTo([lon, lat], zoom);
                }
            }

            var saveViewParams = $.proxy(function() {
                var zoom = this.map.getZoom() !== undefined ? this.map.getZoom() : '',
                    center = this.map.getView().getCenter() !== undefined ? this.map.getView().getCenter() : ['', ''];

                dlfUtils.setCookie('tx-dlf-pageview-zoomLevel', zoom, "lax");
                dlfUtils.setCookie('tx-dlf-pageview-centerLon', center[0], "lax");
                dlfUtils.setCookie('tx-dlf-pageview-centerLat', center[1], "lax");
            }, this);
            this.map.on('moveend', saveViewParams);

          this.addCustomControls(this.images[0]);

            // highlight word in case a highlight field is registered
            this.displayHighlightWord();

            // trigger event after all has been initialize
            $(window).trigger("map-loadend", window);

            // append listener for saving view params in case of flipping pages
            $(window).on("unload", $.proxy(function() {
                // check if image manipulation control exists and if yes deactivate it first for proper recognition of
                // the actual map view
                if (this.imageManipulationControl !== undefined && this.imageManipulationControl.isActive()) {
                    this.imageManipulationControl.deactivate();
                }

                saveViewParams();
            }, this));
        }, this))
        .fail($.proxy(function() {
            this.showImageLoadError();
        }, this));
        this.source = new ol.source.Vector();
        // crop selection style
        this.selection = new ol.interaction.DragBox({
            condition: ol.events.condition.noModifierKeys,
            style: new ol.style.Style({
                stroke: new ol.style.Stroke({
                    color: [0, 0, 255, 1]
                })
            })
        });

        this.initCropping();
};

/**
 * Show a localized error message in the map container when the page image
 * could not be loaded (e.g. the image server is unavailable).
 *
 * @private
 */
dlfViewer.prototype.showImageLoadError = function() {
    var mapContainer = document.getElementById(this.div);
    if (!mapContainer) {
        return;
    }
    // Ensure the container has a visible height and a positioning context so
    // the centered message is shown even without a theme CSS styling it.
    if (getComputedStyle(mapContainer).height === '0px') {
        mapContainer.style.height = '57em';
    }
    if (getComputedStyle(mapContainer).position === 'static') {
        mapContainer.style.position = 'relative';
    }
    var message = document.createElement('div');
    message.className = 'tx-dlf-pageview-error';
    message.id = 'tx-dlf-pageview-error';
    message.style.cssText = 'position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:80%;max-width:32em;text-align:center;font-size:1.1em;line-height:1.4;color:#555;';
    var text = document.createElement('p');
    text.style.cssText = 'margin:0 0 1em;';
    text.textContent = (mapContainer.dataset.dlfPageImageError) || 'The page image could not be loaded because the image server is unavailable.';
    var source = document.createElement('a');
    source.href = this.imageUrls[0] ? this.imageUrls[0].url : '#';
    source.textContent = this.imageUrls[0] ? this.imageUrls[0].url : '';
    source.style.cssText = 'word-break:break-all;font-size:0.8em;color:#888;';
    message.appendChild(text);
    if (source.textContent) {
        message.appendChild(source);
    }
    mapContainer.appendChild(message);
};

dlfViewer.prototype.updateLayerSize = function() {
  this.map.updateSize();
};

/**
 * Generate the OpenLayers layer objects for given image sources. Returns a promise / jQuery deferred object.
 *
 * @param {ImageDesc[]} imageSourceObjs
 * @returns {jQuery.Deferred.<function(array.<ol.layer.Layer>)>}
 *
 * @private
 */
dlfViewer.prototype.initLayer = function(imageSourceObjs) {

    // use deferred for async behavior
    var deferredResponse = new $.Deferred(),
      /**
       * @param {array.<{src: *, width: *, height: *}>} imageSourceData
       * @param {array.<ol.layer.Layer>} layers
       */
      resolveCallback = $.proxy(function(imageSourceData, layers) {
            this.images = imageSourceData;
            deferredResponse.resolve(layers);
        }, this);

    dlfUtils.fetchImageData(imageSourceObjs, this.loadingIndicator)
      .done(function(imageSourceData) {
          resolveCallback(imageSourceData, dlfUtils.createOlLayers(imageSourceData));
      })
      .fail(function() {
          deferredResponse.reject();
      });

    return deferredResponse;
};

/**
 * Start loading scores and store them to `scoresLoaded_` (as jQuery deferred objects).
 *
 * @private
 */
dlfViewer.prototype.initLoadScores = function (image) {
  this.config = dlfScoreUtil.fetchScoreDataFromServer(image, this.score, this.pagebeginning);
  this.scoresLoaded_ = this.config.promise;
  this.tk = this.config.toolkit;
};

/**
 * Start loading fulltexts and store them to `fulltextsLoaded_` (as jQuery deferred objects).
 *
 * @private
 */
dlfViewer.prototype.initLoadFulltexts = function () {
    var cnt = Math.min(this.fulltexts.length, this.images.length);
    var xOffset = 0;
    for (var i = 0; i < cnt; i++) {
        var fulltext = this.fulltexts[i];
        var image = this.images[i];

        if (dlfUtils.isFulltextDescriptor(fulltext)) {
            this.fulltextsLoaded_[i] = dlfFullTextUtils.fetchFullTextDataFromServer(fulltext, image, xOffset);
        }

        xOffset += image.width;
    }
};

dlfViewer.prototype.degreeToRadian = function (degree) {
    return degree * (Math.PI / 180);
};

dlfViewer.prototype.radianToDegree = function (radian) {
    return radian * (180 / Math.PI);
};

/**
 * activates the crop selection
 */
dlfViewer.prototype.activateSelection = function () {
    var viewerObject = this;

    // remove all features
    viewerObject.resetCropSelection();

    // add selection layer and crop interaction
    this.map.addLayer(this.selectionLayer);
    this.map.addInteraction(this.draw);
};

/**
 * reset the crop selection
 */
dlfViewer.prototype.resetCropSelection = function () {
    this.map.removeLayer(this.selectionLayer);
    this.source.clear();
    this.clearCropCoordinates();
    this.setNewCropDrawer(this.source);
};

/**
 * clear the coordinates of the crop selection in the form adding the page to the basket
 */
dlfViewer.prototype.clearCropCoordinates = function () {
    $('#addToBasketForm #startX, #addToBasketForm #startY, #addToBasketForm #endX, #addToBasketForm #endY').val('');
};

/**
 * initialise crop selection
 */
dlfViewer.prototype.initCropping = function () {
    var viewerObject = this;

    var source = new ol.source.Vector({wrapX: false});

    this.selectionLayer = new ol.layer.Vector({
        source: source
    });

    value = 'LineString';
    maxPoints = 2;
    geometryFunction = function(coordinates, geometry) {
        var start = coordinates[0];
        var end = coordinates[1];
        var geomCoordinates = [
            [start, [start[0], end[1]], end, [end[0], start[1]], start]
        ];
        if (geometry) {
            geometry.setCoordinates(geomCoordinates);
        } else {
            geometry = new ol.geom.Polygon(geomCoordinates);
        }

        // add to basket button
        var extent = geometry.getExtent();
        var imageExtent = viewerObject.map.getLayers().item(0).getSource().getProjection().getExtent();

        // The image is placed at [offset, -height, offset + width, 0] in map coordinates, i.e. the y axis points
        // upwards and starts at the top edge of the image. The cutout is sent in pixels of the image with the
        // origin at the top left corner, like the region of the IIIF Image API.
        var cutout = ol.extent.getIntersection(imageExtent, extent);
        var rotation = viewerObject.map.getView().getRotation();

        if (ol.extent.isEmpty(cutout) || ol.extent.getWidth(cutout) < 1 || ol.extent.getHeight(cutout) < 1) {
            // The selection is outside of the image or has no size (yet), so the whole page is added.
            viewerObject.clearCropCoordinates();
        } else {
            // fill form with coordinates
            $('#addToBasketForm #startX').val(Math.round(cutout[0] - imageExtent[0]));
            $('#addToBasketForm #startY').val(Math.round(imageExtent[3] - cutout[3]));
            $('#addToBasketForm #endX').val(Math.round(cutout[2] - imageExtent[0]));
            $('#addToBasketForm #endY').val(Math.round(imageExtent[3] - cutout[1]));
            $('#addToBasketForm #rotation').val(Math.round(viewerObject.radianToDegree(rotation)));
        }

        return geometry;
    };

    this.setNewCropDrawer(source);
};

/**
 * set the draw interaction for crop selection
 */
dlfViewer.prototype.setNewCropDrawer = function (source) {
    viewerObject = this;
    this.draw = new ol.interaction.Draw({
        source: source,
        type: /** @type {ol.geom.GeometryType} */ (value),
        geometryFunction: geometryFunction,
        maxPoints: maxPoints
    });

    // reset crop interaction
    this.draw.on('drawend', function (event) {
        viewerObject.map.removeInteraction(viewerObject.draw);
    });

    this.selectionLayer = new ol.layer.Vector({
        source: source
    });
};

/**
 * add magnifier map
 */
dlfViewer.prototype.addMagnifier = function (rotation) {

    //magnifier map
    var extent = [0, 0, 1000, 1000];

    var layerProj = new ol.proj.Projection({
        code: 'kitodo-image',
        units: 'pixels',
        extent: extent
    });

    this.ovView = new ol.View({
        constrainRotation: false,
        projection: layerProj,
        center: ol.extent.getCenter(extent),
        zoom: 3,
        rotation: rotation,
    });

    this.ovMap = new ol.Map({
        target: 'ov_map',
        view: this.ovView,
        controls: [],
        interactions: []
    });

    this.ovMap.addLayer(dlfUtils.cloneOlLayer(this.map.getLayers().getArray()[0]));

    var mousePosition = null;
    var dlfViewer = this;
    var ovMap = this.ovMap;

    this.map.on('pointermove', function (evt) {
        mousePosition = dlfViewer.map.getEventCoordinate(evt.originalEvent);
        dlfViewer.ovView.setCenter(mousePosition);
    });

    var adjustViews = function(sourceView, destMap) {
            var rotateDiff = sourceView.getRotation() !== destMap.getView().getRotation();
            var centerDiff = sourceView.getCenter() !== destMap.getView().getCenter();

            if (rotateDiff || centerDiff) {
                destMap.getView().setRotation(sourceView.getRotation());
            }
        },
        adjustViewHandler = function(event) {
            adjustViews(event.target, ovMap);
        };

    this.map.getView().on('change:rotation', adjustViewHandler, this.map);
    adjustViews(this.map.getView(), this.ovMap);

    this.initMagnifier = true;
};

/**
 * activates the magnifier map
 */
dlfViewer.prototype.activateMagnifier = function () {
    if (!this.initMagnifier) {
        var rotation = this.map.getView().getRotation();
        this.addMagnifier(rotation);
    }

    if (!this.magnifierEnabled) {
        $('#ov_map').show();
        this.magnifierEnabled = true;
    } else {
        $('#ov_map').hide();
        this.magnifierEnabled = false;
    }
};

/**
 * @constructor
 * @extends {ol.interaction.Pointer}
 */
function Drag() {

    ol.interaction.Pointer.call(this, {
        handleDownEvent: Drag.prototype.handleDownEvent,
        handleDragEvent: Drag.prototype.handleDragEvent,
        handleMoveEvent: Drag.prototype.handleMoveEvent,
        handleUpEvent: Drag.prototype.handleUpEvent
    });

    /**
     * @type {ol.Pixel}
     *
     * @private
     */
    this.coordinate_ = null;

    /**
     * @type {string|undefined}
     *
     * @private
     */
    this.cursor_ = 'pointer';

    /**
     * @type {ol.Feature}
     *
     * @private
     */
    this.feature_ = null;

    /**
     * @type {string|undefined}
     *
     * @private
     */
    this.previousCursor_ = undefined;
}
