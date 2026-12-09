/**
 * @version    5.0
 * @package    Simple RSS Feed Reader (module)
 * @author     JoomlaWorks - https://www.joomlaworks.net
 * @copyright  Copyright (c) 2006 - 2026 JoomlaWorks Ltd. All rights reserved.
 * @license    GNU/GPL license: https://www.gnu.org/copyleft/gpl.html
 */

/* Template: Video Showcase. Plays videos in place and switches the player to the video picked in the list. */
(function () {
    'use strict';

    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // Swap a YouTube poster for its high-resolution version, if there is one (missing ones are a 120px placeholder)
    function upgradePoster(img) {
        var hires = img.getAttribute('data-srfr-hires');
        if (!hires) {
            return;
        }
        img.removeAttribute('data-srfr-hires');
        var probe = new Image();
        probe.onload = function () {
            if (probe.naturalWidth > 120) {
                img.src = hires;
            }
        };
        probe.src = hires;
    }

    function play(button) {
        var player = button.parentNode;
        var iframe = document.createElement('iframe');
        iframe.src = button.getAttribute('data-srfr-embed');
        iframe.title = button.getAttribute('data-srfr-title') || '';
        iframe.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share';
        iframe.allowFullscreen = true;
        iframe.referrerPolicy = 'strict-origin-when-cross-origin';
        player.srfrButton = button;
        player.replaceChild(iframe, button);
        iframe.focus();
    }

    // Stop a playing video by putting its poster back
    function stop(feature) {
        var player = feature.querySelector('.srfrVideoPlayer');
        var iframe = player && player.querySelector('iframe');
        if (iframe && player.srfrButton) {
            player.replaceChild(player.srfrButton, iframe);
        }
    }

    function init(container) {
        if (container.getAttribute('data-srfr-ready')) {
            return;
        }
        container.setAttribute('data-srfr-ready', '1');

        var features = container.querySelectorAll('.srfrVideoFeature');
        var items = container.querySelectorAll('.srfrVideoItem');
        var stage = container.querySelector('.srfrVideoStage');

        if (features[0]) {
            var poster = features[0].querySelector('img[data-srfr-hires]');
            if (poster) {
                upgradePoster(poster);
            }
        }

        container.addEventListener('click', function (event) {
            var button = event.target.closest('button.srfrVideoPlay');
            if (button && container.contains(button)) {
                play(button);
                return;
            }

            var link = event.target.closest('.srfrVideoLink');
            if (!link || !container.contains(link) || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }
            var target = features[parseInt(link.getAttribute('data-srfr-index'), 10)];
            var targetButton = target && target.querySelector('button.srfrVideoPlay');
            if (!targetButton) {
                return; // not a playable video: open the link
            }
            event.preventDefault();

            for (var i = 0; i < features.length; i++) {
                if (features[i] !== target && !features[i].hidden) {
                    stop(features[i]);
                    features[i].hidden = true;
                }
            }
            target.hidden = false;
            for (var j = 0; j < items.length; j++) {
                if (items[j].contains(link)) {
                    items[j].setAttribute('aria-current', 'true');
                } else {
                    items[j].removeAttribute('aria-current');
                }
            }
            var targetPoster = target.querySelector('img[data-srfr-hires]');
            if (targetPoster) {
                upgradePoster(targetPoster);
            }
            if (stage && stage.getBoundingClientRect().top < 0) {
                stage.scrollIntoView({behavior: reduceMotion ? 'auto' : 'smooth', block: 'start'});
            }
            play(targetButton);
        });
    }

    function initAll() {
        var containers = document.querySelectorAll('.srfrVideoShowcase');
        for (var i = 0; i < containers.length; i++) {
            init(containers[i]);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }
})();
