import Index from './Index.vue'
import {createApp} from 'vue';
import {Divider, Input, Button, Tooltip, Badge, Avatar, Popover, Dropdown, Menu, Tabs, Spin, Empty, Drawer, Tree} from 'ant-design-vue';
import {createStyleTag, setCurrentPrimaryColor} from 'vue3/js/common';
import 'vue3/main.less';

const app = createApp(Index, {
  homepage: $('#header').data('homepage'),
  siteLogo: $('#header').data('siteLogo'),
  siteLogoAsset: $('#header').data('siteLogoAsset'),
  siteName: $('#header').data('siteName'),
  siteSlogan: $('#header').data('siteSlogan'),
  showSwitchLocale: $('#header').data('showSwitchLocale'),
  appUser: $('#header').data('appUser'),
  cnHref: $('#header').data('cnHref'),
  enHref: $('#header').data('enHref'),
  loginHref: $('#header').data('loginHref'),
  registerHref: $('#header').data('registerHref'),
  messageSetting: $('#header').data('messageSetting'),
  avatarSrc: $('#header').data('avatarSrc'),
  myOrdersHref: $('#header').data('myOrdersHref'),
  settingHref: $('#header').data('settingHref'),
  logoutHref: $('#header').data('logoutHref'),
  adminHref: $('#header').data('adminHref'),
  myHref: $('#header').data('myHref'),
  myCoursesLearningHref: $('#header').data('myCoursesLearningHref'),
  hasPermission: $('#header').data('hasPermission'),
  isTeacher: $('#header').data('isTeacher'),
  notificationHref: $('#header').data('notificationHref'),
  messageHref: $('#header').data('messageHref'),
  navigations: $('#header').data('navigations'),
  vipLevel: $('#header').data('vipLevel'),
  balance: $('#header').data('balance'),
});

app.use(Divider);
app.use(Input);
app.use(Button);
app.use(Tooltip);
app.use(Badge);
app.use(Avatar);
app.use(Popover);
app.use(Dropdown);
app.use(Menu);
app.use(Tabs);
app.use(Spin);
app.use(Empty);
app.use(Drawer);
app.use(Tree);

setCurrentPrimaryColor(app);

if (process.env.NODE_ENV === 'production') {
  createStyleTag(`/static-dist/vue3/js/themes/marketing/header/index.css?${window.app.version}`);
}

app.mount('#header');