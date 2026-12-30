<?php
declare(strict_types=1);

// Rank images are now imported directly from TargetPicturesFolder by Power BI.
// This legacy command is intentionally disabled: it must not create a "powerbi" folder.
fwrite(STDOUT, "Rank-image thumbnail generation is disabled. Power BI reads the original images directly from TargetPicturesFolder.\n");
exit(0);
