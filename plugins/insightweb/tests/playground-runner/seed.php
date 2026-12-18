<?php
header( 'Content-Type: text/plain; charset=utf-8' );
require '/wordpress/wp-load.php';
global $wpdb;
echo "tables ready: ", ( function_exists('insightweb_rec_ready') && insightweb_rec_ready() ? 'yes' : 'no' ), "\n";
if ( function_exists( 'insightweb_rec_daily' ) ) { $r = insightweb_rec_daily( true ); echo "daily returned: ", is_scalar( $r ) ? var_export( $r, true ) : gettype( $r ), "\n"; }
echo "issues: ", (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . insightweb_rec_table( 'issues' ) ), "\n";
