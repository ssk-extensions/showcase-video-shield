/*
 * Showcase Video Shield - two-click video embeds.
 * (C) 2026 SSK-Extensions (Schule für mittelalterlichen Schwertschaukampf UG) - GNU GPL v2 or later
 *
 * On click, the placeholder is replaced by the embed. Before that, not a single request
 * goes to YouTube or Vimeo.
 */
(function () {
    'use strict';

    function open(button) {
        var box = button.parentNode;
        var url = button.getAttribute('data-svs-url');
        var name = button.getAttribute('data-svs-name') || 'Video';

        if (!url) {
            return;
        }

        var stage = document.createElement('div');
        stage.className = 'svs-stage';

        var frame = document.createElement('iframe');
        frame.src = url;
        frame.title = name;
        frame.setAttribute('allow', 'autoplay; fullscreen; encrypted-media; picture-in-picture');
        frame.setAttribute('allowfullscreen', 'allowfullscreen');
        frame.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
        frame.setAttribute('frameborder', '0');

        stage.appendChild(frame);
        box.replaceChild(stage, button);
        box.classList.add('svs-open');

        // Keep keyboard users where they are.
        try {
            frame.focus({ preventScroll: true });
        } catch (e) {
            /* older browsers cannot do this - no reason for an error */
        }
    }

    // One listener on the document instead of one per video.
    document.addEventListener('click', function (event) {
        var button = event.target.closest ? event.target.closest('.svs-button') : null;

        if (button) {
            event.preventDefault();
            open(button);
        }
    });
}());
