import axios from 'axios';
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

if (typeof window !== 'undefined' && window.location.pathname.startsWith('/vendor-portal')) {
    window.axios.defaults.xsrfCookieName = 'TPRM-XSRF-TOKEN';
    window.axios.defaults.xsrfHeaderName = 'X-TPRM-XSRF-TOKEN';
}
