import Index from './Index.vue'
import {createApp} from 'vue';
import {Button, Tabs, Dropdown, Menu, Carousel, Divider, Radio, Popover, Avatar, Popconfirm, Input, InputNumber, Upload, Switch, Tooltip, Select, TreeSelect, Drawer, Pagination, Empty, Modal, Table, Tour} from 'ant-design-vue';
import {createStyleTag, setCurrentPrimaryColor} from 'vue3/js/common';
import 'vue3/main.less';

const app = createApp(Index, {
});

app.use(Button);
app.use(Tabs);
app.use(Dropdown);
app.use(Menu);
app.use(Carousel);
app.use(Divider);
app.use(Radio);
app.use(Popover);
app.use(Avatar);
app.use(Popconfirm);
app.use(Input);
app.use(InputNumber);
app.use(Upload);
app.use(Switch);
app.use(Tooltip);
app.use(Select);
app.use(TreeSelect);
app.use(Drawer);
app.use(Pagination);
app.use(Empty);
app.use(Modal);
app.use(Table);
app.use(Tour);

setCurrentPrimaryColor(app);

if (process.env.NODE_ENV === 'production') {
  createStyleTag(`/static-dist/vue3/js/themes/marketing/edit/index.css?${window.app.version}`);
}

app.mount('#edit');
