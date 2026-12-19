/**
 * The default @wordpress/scripts build, plus the plugin's node_modules for code in packages/kits-ui (it sits outside the plugin).
 */
const path = require( 'path' );
const config = require( '@wordpress/scripts/config/webpack.config' );

module.exports = {
	...config,
	resolve: {
		...config.resolve,
		modules: [ path.resolve( __dirname, 'node_modules' ), ...( config.resolve?.modules || [ 'node_modules' ] ) ],
	},
};
