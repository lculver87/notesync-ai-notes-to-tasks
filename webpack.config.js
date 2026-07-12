const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );
const path = require( 'path' );

module.exports = {
	...defaultConfig,
	entry: {
		hud: path.resolve( __dirname, 'src/hud/index.js' ),
	},
};
