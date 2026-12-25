const defaultConfig = require('@wordpress/scripts/config/webpack.config');
const CopyWebpackPlugin = require('copy-webpack-plugin');
const path = require('path');
const RemoveEmptyScriptsPlugin = require('webpack-remove-empty-scripts');

module.exports = [
    {
        ...defaultConfig,
        entry: {
            ...defaultConfig.entry(),
            'css/admin': './src/css/admin.scss',
            'css/block-editor': './src/css/block-editor.scss',
            'css/media-library': './src/css/media-library.scss',
            'css/template-studio': './src/css/template-studio.scss',
            'js/block-editor': './src/js/block-editor.js',
            'js/media-library': './src/js/media-library.js',
            'js/template-studio': './src/js/template-studio/index.js',
            'js/settings': './src/js/settings/index.js',
            'css/settings': './src/css/settings.scss',
            'js/bulk': './src/js/bulk/index.js',
            'css/bulk': './src/css/bulk.scss',
            'js/setup': './src/js/setup/index.js',
            'css/setup': './src/css/setup.scss',
            'js/alt-text': './src/js/alt-text.js',
            'js/optimise': './src/js/optimise/index.js',
            'css/optimise': './src/css/optimise.scss',
            'js/image-editor': './src/js/image-editor/index.js',
            'css/image-editor': './src/css/image-editor.scss',
            'js/notices': './src/js/notices.js',
            'js/templates': './src/js/templates/index.js',
            'css/templates': './src/css/templates.scss',
        },
        // Fonts are copied for the server and loaded only when a layer uses one; keep size hints for bundles.
        performance: {
            assetFilter: ( file ) => ! /\.(ttf|otf)$/.test( file ),
        },
        output: {
            ...defaultConfig.output,
            filename: '[name].js',
            path: __dirname + '/assets/',
        },
        plugins: [
            ...defaultConfig.plugins,
			// Copy images to the assets folder.
			new CopyWebpackPlugin({
				patterns: [
					// {
					// 	from: path.resolve(__dirname, 'src/images'),
					// 	to: path.resolve(__dirname, 'assets/images'),
					// },
					{
						from: path.resolve(__dirname, 'src/fonts'),
						to: path.resolve(__dirname, 'assets/fonts'),
					}
				]
			}),
            new RemoveEmptyScriptsPlugin({
                stage: RemoveEmptyScriptsPlugin.STAGE_AFTER_PROCESS_PLUGINS,
                remove: /\.(js)$/,
            }),
        ],
    },
];
