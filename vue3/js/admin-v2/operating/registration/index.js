import {createApp} from 'vue';
import {
  Alert,
  Button,
  Checkbox,
  DatePicker,
  Descriptions,
  Divider,
  Dropdown,
  Empty,
  Form,
  Input,
  InputNumber,
  Menu,
  Modal,
  Pagination,
  Popconfirm,
  Progress,
  Radio,
  Select,
  Space,
  Spin,
  Switch,
  Table,
  Tabs,
  Tag,
  Tooltip,
  Upload,
  message,
} from 'ant-design-vue';
import 'ant-design-vue/dist/reset.css';
import 'vue3/main.less';
import {createStyleTag, setCurrentPrimaryColor} from 'vue3/js/common';
import router from './router';
import Index from './Index.vue';

const mountElement = document.getElementById('app');
const app = createApp(Index);

message.config({
  top: '90px',
});

app.use(router);
[
  Alert,
  Button,
  Checkbox,
  DatePicker,
  Descriptions,
  Divider,
  Dropdown,
  Empty,
  Form,
  Input,
  InputNumber,
  Menu,
  Modal,
  Pagination,
  Popconfirm,
  Progress,
  Radio,
  Select,
  Space,
  Spin,
  Switch,
  Table,
  Tabs,
  Tag,
  Tooltip,
  Upload,
].forEach(component => app.use(component));

setCurrentPrimaryColor(app);

if (process.env.NODE_ENV === 'production') {
  createStyleTag(`/static-dist/vue3/js/admin-v2/operating/registration/index.css?${window.app.version}`);
}

app.mount(mountElement);
