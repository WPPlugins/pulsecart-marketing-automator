<?php
/**
 * Outer HTML wrapper for plugin-sent emails. Replace `{{content}}` with the rendered body.
 *
 * @package PulseCart
 */
defined( 'ABSPATH' ) || exit;
$pulsecart_site_name = get_bloginfo( 'name' );
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>"><head><meta charset="utf-8"><title><?php echo esc_html( $pulsecart_site_name ); ?></title></head>
<body style="margin:0;padding:0;background:#F8FAFC;font-family:-apple-system,Segoe UI,Roboto,sans-serif;color:#0F172A;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F8FAFC;padding:32px 0;">
	<tr><td align="center">
		<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="background:#fff;border-radius:14px;overflow:hidden;box-shadow:0 6px 24px rgba(15,23,42,.08);">
			<tr><td style="padding:24px 28px;background:linear-gradient(135deg,#5B5BF7,#FF7A59);color:#fff;font-weight:700;font-size:18px;"><?php echo esc_html( $pulsecart_site_name ); ?></td></tr>
			<tr><td style="padding:28px;font-size:15px;line-height:1.55;">{{content}}</td></tr>
			<tr><td style="padding:18px 28px;background:#F8FAFC;color:#64748B;font-size:12px;text-align:center;"><?php echo esc_html( $pulsecart_site_name ); ?> · <?php echo esc_url( home_url() ); ?><?php if ( ! empty( $pulsecart_unsubscribe_url ) ) : ?><br><a href="<?php echo esc_url( $pulsecart_unsubscribe_url ); ?>" style="color:#64748B;"><?php esc_html_e( 'Unsubscribe', 'pulsecart-marketing-automator' ); ?></a><?php endif; ?></td></tr>
		</table>
	</td></tr>
</table>
</body></html>
