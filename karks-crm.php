<?php
/**
 * Plugin Name: Karks CRM – Invoicing, Billing & Customer Management
 * Plugin URI: https://karks-crm.com
 * Description: Manage customers, services, and invoices across multiple companies.
 * Version: 1.0.1
 * Author: Eric Karkovack
 * Author URI: https://karks.com
 * Text Domain: karks-crm
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * License: GPL v3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KCRM_VERSION', '1.0.1' );
define( 'KCRM_DB_VERSION', '1.18.0' );
define( 'KCRM_PLUGIN_FILE', __FILE__ );
define( 'KCRM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'KCRM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Capability required to manage companies/customers/services/invoices,
 * in wp-admin or on the front end. Granted to Administrators and to the
 * kcrm_manager role (see KCRM_Activator::add_role_and_caps()).
 */
define( 'KCRM_CAPABILITY', 'kcrm_manage' );

if ( file_exists( KCRM_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
	require_once KCRM_PLUGIN_DIR . 'vendor/autoload.php';
}

require_once KCRM_PLUGIN_DIR . 'includes/class-kcrm-activator.php';
require_once KCRM_PLUGIN_DIR . 'includes/class-kcrm-db.php';
require_once KCRM_PLUGIN_DIR . 'includes/class-kcrm-csv-import.php';

require_once KCRM_PLUGIN_DIR . 'includes/models/class-kcrm-model-base.php';
require_once KCRM_PLUGIN_DIR . 'includes/models/class-kcrm-company.php';
require_once KCRM_PLUGIN_DIR . 'includes/models/class-kcrm-customer.php';
require_once KCRM_PLUGIN_DIR . 'includes/models/class-kcrm-service.php';
require_once KCRM_PLUGIN_DIR . 'includes/models/class-kcrm-invoice.php';
require_once KCRM_PLUGIN_DIR . 'includes/models/class-kcrm-invoice-type.php';
require_once KCRM_PLUGIN_DIR . 'includes/models/class-kcrm-invoice-item.php';
require_once KCRM_PLUGIN_DIR . 'includes/models/class-kcrm-payment.php';
require_once KCRM_PLUGIN_DIR . 'includes/models/class-kcrm-invoice-email.php';
require_once KCRM_PLUGIN_DIR . 'includes/models/class-kcrm-activity.php';

require_once KCRM_PLUGIN_DIR . 'includes/class-kcrm-context.php';
require_once KCRM_PLUGIN_DIR . 'includes/class-kcrm-company-transfer.php';
require_once KCRM_PLUGIN_DIR . 'includes/class-kcrm-colors.php';
require_once KCRM_PLUGIN_DIR . 'includes/class-kcrm-countries.php';
require_once KCRM_PLUGIN_DIR . 'includes/class-kcrm-merge-tags.php';
require_once KCRM_PLUGIN_DIR . 'includes/class-kcrm-activity-feed.php';
require_once KCRM_PLUGIN_DIR . 'includes/controllers/class-kcrm-controller-base.php';
require_once KCRM_PLUGIN_DIR . 'includes/controllers/class-kcrm-companies-controller.php';
require_once KCRM_PLUGIN_DIR . 'includes/controllers/class-kcrm-customers-controller.php';
require_once KCRM_PLUGIN_DIR . 'includes/controllers/class-kcrm-services-controller.php';
require_once KCRM_PLUGIN_DIR . 'includes/controllers/class-kcrm-invoices-controller.php';
require_once KCRM_PLUGIN_DIR . 'includes/controllers/class-kcrm-activity-controller.php';

require_once KCRM_PLUGIN_DIR . 'includes/class-kcrm.php';
require_once KCRM_PLUGIN_DIR . 'includes/class-kcrm-front.php';
require_once KCRM_PLUGIN_DIR . 'includes/class-kcrm-demo-seeder.php';

register_activation_hook( __FILE__, array( 'KCRM_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'KCRM_Activator', 'deactivate' ) );

add_action( KCRM_Activity::PRUNE_HOOK, array( 'KCRM_Activity', 'prune_expired' ) );

/**
 * Only ever fired by the WordPress Playground preview's blueprint runPHP step
 * (see .wordpress-org/blueprints/blueprint.json) -- never on a real install.
 * Triggered via do_action() rather than the blueprint require()'ing this
 * file's path itself, since that path isn't guaranteed to be readable yet at
 * the moment the blueprint's runPHP step executes.
 */
add_action( 'kcrm_run_demo_seeder', array( 'KCRM_Demo_Seeder', 'maybe_seed' ) );

/**
 * Boot the plugin.
 */
function kcrm_run() {
	$plugin = new KCRM_Plugin();
	$plugin->run();

	$front = new KCRM_Front();
	$front->run();
}
add_action( 'plugins_loaded', 'kcrm_run' );
