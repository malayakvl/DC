import React from 'react';

// Schematic maxillary sinus contour in dental chart coordinates.
export default function MaxilaryRight({ className = '' }) {
  return (
    <g id="Maxillary_r" className={['df-sinus', className].filter(Boolean).join(' ')}>
      <path
        id="Maxillary_x5F_r_2_"
        className="st36"
        transform="translate(2097 0) scale(-1 1)"
        d="M 308 92
           C 374 86 455 88 527 90
           C 602 92 679 86 744 92
           C 750 135 744 184 729 220
           C 722 237 707 245 692 239
           C 675 232 667 218 651 221
           C 633 224 631 250 611 254
           C 588 260 573 238 552 239
           C 531 240 519 260 494 257
           C 467 254 453 232 432 229
           C 410 226 400 247 379 245
           C 351 243 327 229 315 203
           C 299 168 294 122 308 92 Z"
      />
    </g>
  );
}
