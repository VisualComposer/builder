<?php
/**
 * Shown instead of the editor when an update is pending that the current user can't run.
 *
 * @var string $notice
 */
if (!defined('ABSPATH')) {
    header('Status: 403 Forbidden');
    header('HTTP/1.1 403 Forbidden');
    exit;
}
$outputHelper = vchelper('Output');
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php echo esc_attr(get_bloginfo('charset', 'display')); ?>" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="robots" content="noindex, nofollow" />
    <title><?php echo esc_html__('Visual Composer: Update', 'visualcomposer'); ?></title>
    <style>
        body { background: #f0f0f1; color: #3c434a; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; font-size: 14px; margin: 0; }
        .vcv-update-notice-wrapper { max-width: 640px; margin: 15vh auto 0; padding: 0 20px; }
        .vcv-update-notice { background: #fff; border-left: 4px solid #dba617; box-shadow: 0 1px 1px rgba(0, 0, 0, .04); padding: 1px 12px; }
        .vcv-update-notice p { margin: .8em 0; line-height: 1.5; }
    </style>
</head>
<body>
<div class="vcv-update-notice-wrapper">
    <?php $outputHelper->printNotEscaped($notice); ?>
    <p><a href="<?php echo esc_url(admin_url()); ?>"><?php echo esc_html__('Back to the dashboard', 'visualcomposer'); ?></a></p>
</div>
</body>
</html>
