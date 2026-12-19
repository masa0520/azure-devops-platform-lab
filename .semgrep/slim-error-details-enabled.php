<?php
// Test fixture for `semgrep --test`. Never executed.

// ruleid: slim-error-details-enabled
$app->addErrorMiddleware(true, true, true);

// ok: slim-error-details-enabled
$app->addErrorMiddleware(false, false, false);
