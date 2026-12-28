<?php
/**
 * Test template: prints, opens its own buffer, then fails.
 *
 * @package AuthFlowSync_Oidc
 */

echo 'partial output';
ob_start();
echo 'nested output';
throw new RuntimeException( 'Template failed.' );
