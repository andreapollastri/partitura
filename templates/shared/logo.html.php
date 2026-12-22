<?php
/*
 * The Partitura mark: a robot that reads music, in one colour. Its eyes are
 * the heads of two notes and their stems leave the head as its antennas. It
 * inherits the text colour, and the face is cut out, so whatever is behind
 * it shows through. 32px grid.
 */
?>
<?php $robotMask = 'pt-robot-'.substr(md5(uniqid('', true)), 0, 8); ?>
<svg class="<?= $this->e($class ?? 'logo') ?>" viewBox="0 0 32 32" aria-hidden="true" focusable="false">
    <defs>
        <mask id="<?= $this->e($robotMask) ?>" maskUnits="userSpaceOnUse" x="0" y="0" width="32" height="32">
            <rect width="32" height="32" fill="#fff"/>
            <g fill="#000">
                <ellipse cx="12.1" cy="17.6" rx="2.45" ry="1.95" transform="rotate(-18 12.1 17.6)"/>
                <ellipse cx="19.13" cy="16.6" rx="2.45" ry="1.95" transform="rotate(-18 19.13 16.6)"/>
                <path d="M13.3 10.7h1.35v6.9H13.3zM20.35 10.7h1.35v5.9h-1.35z"/>
                <rect x="12.4" y="21.9" width="7.2" height="1.6" rx=".8"/>
            </g>
        </mask>
    </defs>
    <g fill="currentColor">
        <path d="M13.3 10.8V5L21.7 3.5v7.3h-1.35V6.05l-5.7 1.02v3.73z"/>
        <rect x="4.4" y="15.4" width="3" height="5.2" rx="1.3"/>
        <rect x="24.6" y="15.4" width="3" height="5.2" rx="1.3"/>
        <rect x="7.4" y="10.8" width="17.2" height="15.2" rx="3.6" mask="url(#<?= $this->e($robotMask) ?>)"/>
    </g>
</svg>
