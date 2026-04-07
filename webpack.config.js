const defaultConfig = require('@wordpress/scripts/config/webpack.config');
const path = require('path');

module.exports = {
    ...defaultConfig,
    entry: {
        'admin-slot-manager': path.resolve(
            __dirname,
            'src/js/admin/slot-manager/index.js'
        ),
        'frontend-slot-selector': path.resolve(
            __dirname,
            'src/js/frontend/slot-selector/view.js'
        ),
    },
    output: {
        ...defaultConfig.output,
        path: path.resolve(__dirname, 'build'),
    },
};
