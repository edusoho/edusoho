import {createRouter, createWebHashHistory} from 'vue-router';
import ProjectList from './ProjectList.vue';
import ProjectEditor from './ProjectEditor.vue';
import FormBuilder from './FormBuilder.vue';

export default createRouter({
  history: createWebHashHistory(),
  routes: [
    {path: '/', name: 'projects', component: ProjectList},
    {path: '/project', name: 'project-editor', component: ProjectEditor},
    {path: '/project/:id/form', name: 'form-builder', component: FormBuilder},
  ],
});
