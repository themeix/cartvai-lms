<?php
/**
 * Printable certificate (standalone page).
 *
 * Override: yourtheme/cartvai-lms/certificate.php
 * Variables: $data (array) — see CVLMS_Certificates::maybe_render().
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cvlms_body = strtr(
	(string) $data['body'],
	array(
		'{student}' => $data['student_name'],
		'{course}'  => $data['course_title'],
		'{date}'    => $data['issued'],
		'{site}'    => $data['site_name'],
	)
);
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<meta name="robots" content="noindex, nofollow" />
<title>
<?php
/* translators: 1: student name, 2: course title. */
echo esc_html( sprintf( __( 'Certificate – %1$s – %2$s', 'cartvai-lms' ), $data['student_name'], $data['course_title'] ) );
?>
</title>
<?php wp_print_styles( 'cvlms-certificate' ); ?>
<style>:root{--cvlms-cert-accent:<?php echo esc_html( sanitize_hex_color( $data['accent'] ) ?: '#2563eb' ); ?>;}</style>
</head>
<body class="cvlms-cert-page">
	<div class="cvlms-cert-toolbar">
		<span><?php echo esc_html( sprintf( /* translators: %s: verification ID */ __( 'Verification ID: %s', 'cartvai-lms' ), $data['cert']->cert_code ) ); ?></span>
		<button type="button" class="cvlms-cert-print" data-cvlms-print><?php esc_html_e( 'Print / Save as PDF', 'cartvai-lms' ); ?></button>
	</div>

	<main class="cvlms-cert cvlms-cert--<?php echo esc_attr( $data['template'] ); ?>">
		<div class="cvlms-cert__frame">
			<header class="cvlms-cert__header">
				<?php if ( $data['logo_url'] ) : ?>
					<img class="cvlms-cert__logo" src="<?php echo esc_url( $data['logo_url'] ); ?>" alt="<?php echo esc_attr( $data['site_name'] ); ?>" />
				<?php else : ?>
					<div class="cvlms-cert__site"><?php echo esc_html( $data['site_name'] ); ?></div>
				<?php endif; ?>
			</header>

			<h1 class="cvlms-cert__title"><?php echo esc_html( $data['title'] ); ?></h1>
			<p class="cvlms-cert__presented"><?php esc_html_e( 'This is proudly presented to', 'cartvai-lms' ); ?></p>
			<p class="cvlms-cert__student"><?php echo esc_html( $data['student_name'] ); ?></p>
			<p class="cvlms-cert__body"><?php echo esc_html( $cvlms_body ); ?></p>
			<p class="cvlms-cert__course"><?php echo esc_html( $data['course_title'] ); ?></p>

			<footer class="cvlms-cert__footer">
				<div class="cvlms-cert__col">
					<span class="cvlms-cert__value"><?php echo esc_html( $data['issued'] ); ?></span>
					<span class="cvlms-cert__label"><?php esc_html_e( 'Date of issue', 'cartvai-lms' ); ?></span>
				</div>
				<div class="cvlms-cert__seal" aria-hidden="true">
					<svg viewBox="0 0 24 24" width="44" height="44" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="6"/><path d="M15.5 13L17 22l-5-3-5 3 1.5-9"/></svg>
				</div>
				<div class="cvlms-cert__col">
					<?php if ( $data['sign_url'] ) : ?>
						<img class="cvlms-cert__sign" src="<?php echo esc_url( $data['sign_url'] ); ?>" alt="" />
					<?php else : ?>
						<span class="cvlms-cert__value cvlms-cert__value--sign"><?php echo esc_html( $data['sign_name'] ); ?></span>
					<?php endif; ?>
					<span class="cvlms-cert__label"><?php echo esc_html( $data['sign_url'] ? trim( $data['sign_name'] . ' · ' . $data['sign_title'], ' ·' ) : $data['sign_title'] ); ?></span>
				</div>
			</footer>
			<p class="cvlms-cert__verify"><?php echo esc_html( sprintf( /* translators: %s: verification ID */ __( 'Verify this certificate with ID %s', 'cartvai-lms' ), $data['cert']->cert_code ) ); ?> · <?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></p>
		</div>
	</main>
	<?php wp_print_scripts( 'cvlms-certificate' ); ?>
</body>
</html>
