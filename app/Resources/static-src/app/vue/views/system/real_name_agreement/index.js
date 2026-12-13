import { createVueApp } from 'app/vue/utils/vue-creator';

const routes = [
  {
    path: '/',
    name: 'RealNameAgreementSettings',
    component: () => import(/* webpackChunkName: "app/vue/dist/RealNameAgreementSettings" */ 'app/vue/views/system/real_name_agreement/index.vue')
  }
];

createVueApp('#app', routes);
