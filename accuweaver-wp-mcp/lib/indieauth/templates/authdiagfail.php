<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
 
<div>
<h3><?php esc_html_e( 'Authorization has Failed', 'accuweaver-wp-mcp' ); ?></h3>

<p> <?php esc_html_e( 'The authorization header was not returned on this test, which means that your server may be stripping the Authorization header. This is needed for IndieAuth to work correctly.', 'accuweaver-wp-mcp' ); ?>
<p> <?php esc_html_e( 'If you are on Apache, try adding this line to your .htaccess file:', 'accuweaver-wp-mcp' ); ?></p>
<p><code>SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1</code></p>

<p><?php esc_html_e( 'If that doesnt work, try this:', 'accuweaver-wp-mcp' ); ?></p>
<p><code>RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]</code></p>

<p><?php esc_html_e( 'If you are on nginx with PHP-FPM, add this line to the location block that passes requests to PHP:', 'accuweaver-wp-mcp' ); ?></p>
<p><code>fastcgi_param HTTP_AUTHORIZATION $http_authorization;</code></p>
<p>
<?php esc_html_e( 'If that does not work either, you may need to ask your hosting provider to reconfigure to allow the Authorization header to be passed. If they refuse, you can pass it through Apache with an alternate name. The plugin searches for the header in REDIRECT_HTTP_AUTHORIZATION, as some FastCGI implementations store the header in this location.', 'accuweaver-wp-mcp' ); ?> </p>
</div>
