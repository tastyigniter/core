/**
 * Load required plugins.
 */
window.Popper = require('@popperjs/core');
window.bootstrap = require('bootstrap');
window.Cookies = require('js-cookie');
window.moment = require('moment');

window.Swal = require('sweetalert2/dist/sweetalert2.js');
const dropzone = require('dropzone');
window.Dropzone = dropzone.Dropzone || dropzone.default || dropzone;

require('./core');
require('./partials/request');
require('./partials/loader.bar');
require('./partials/loader.progress');
require('./partials/flashmessage');
require('./partials/toggler');
require('./partials/trigger');
require('./partials/preset');
require('./partials/selectlist');
require('./partials/utils');
require('./partials/positiondropdown');
