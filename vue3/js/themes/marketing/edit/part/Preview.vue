<script setup>
import { v4 as uuidv4 } from 'uuid';
import {nextTick, onBeforeUnmount, onMounted, reactive, ref} from 'vue';
import draggable from 'vuedraggable';
import Placeholder from '../../part/Placeholder.vue';
import Header from '../../part/Header.vue';
import Nav from '../../part/Nav.vue';
import Course from '../../part/Course.vue';
import Classroom from '../../part/Classroom.vue';
import ItemBankExercises from '../../part/ItemBankExercises.vue';
import Banner from '../../part/Banner.vue';
import OpenCourse from '../../part/OpenCourse.vue';
import Vip from '../../part/Vip.vue';
import Article from '../../part/Article.vue';
import Teacher from '../../part/Teacher.vue';
import Footer from '../../part/Footer.vue';

const props = defineProps({
  showPlaceholder: Boolean,
  mode: 'edit' | 'preview',
  scrollContainer: HTMLElement | null,
  willInsertIndex: Number,
  synchronizationNav: {
    type: Boolean,
    default: false
  },
  synchronizationFriendlyLink: {
    type: Boolean,
    default: false
  },
  synchronizationQualifications: {
    type: Boolean,
    default: false
  },
});

const homepageSetting = defineModel('homepageSetting', { type: Object, default: {} })
const selectedIndex = defineModel('selectedIndex', { type: Number, default: 0 })

const componentMap = {
  'globalNavigation': Header,
  'navigationContent': Nav,
  'course': Course,
  'classroom': Classroom,
  'itemBankExercise': ItemBankExercises,
  'banner': Banner,
  'openCourse': OpenCourse,
  'teacher': Teacher,
  'vip': Vip,
  'article': Article,
  'footer': Footer,
};

function onEdit(val) {
  selectedIndex.value = val.index;
}
async function onUp() {
  [homepageSetting.value.content[selectedIndex.value], homepageSetting.value.content[selectedIndex.value - 1]] = [homepageSetting.value.content[selectedIndex.value - 1], homepageSetting.value.content[selectedIndex.value]];
  selectedIndex.value = selectedIndex.value - 1;
  await nextTick();
  scrollItemToTop(selectedIndex.value);
}
async function onDown() {
  [homepageSetting.value.content[selectedIndex.value], homepageSetting.value.content[selectedIndex.value + 1]] = [homepageSetting.value.content[selectedIndex.value + 1], homepageSetting.value.content[selectedIndex.value]];
  selectedIndex.value = selectedIndex.value + 1;
  await nextTick();
  scrollItemToTop(selectedIndex.value);
}
function onRemove() {
  homepageSetting.value.content = homepageSetting.value.content.filter((_, index) => index !== selectedIndex.value);
  selectedIndex.value = -1;
}
function onAdd(event) {
  selectedIndex.value = event.newIndex;
  homepageSetting.value.content = homepageSetting.value.content.map((item, index) => {
    if (index === event.newIndex) {
      return reactive({
        ...item,
        id: uuidv4(),
      })
    }
    return reactive(item);
  })
}

const itemRefs = ref([]);
function scrollItemToTop(targetIndex) {
  const container = props.scrollContainer;
  const targetItem = itemRefs.value[targetIndex].$el;

  if (!container || !targetItem) return;

  const targetRect = targetItem.getBoundingClientRect();
  const containerRect = container.getBoundingClientRect();
  const offsetFromTop = targetRect.top - containerRect.top;

  container.scrollTo({
    top: container.scrollTop + offsetFromTop,
    behavior: 'auto'
  });
}

const placeholderStyle = ref({
  display: 'none',
  top: '0px',
  left: '0px',
  width: '0px',
  height: '0px',
});

let ghostCheckTimer;
onMounted(() => {
  ghostCheckTimer = setInterval( () => {
    const ghostEl = document.querySelector('.marketing-theme-ghost-hidden');

    if (!ghostEl) {
      placeholderStyle.value.display = 'none';
      return;
    }

    const rect = ghostEl.getBoundingClientRect();
    placeholderStyle.value = {
      display: 'block',
      position: 'fixed',
      top: `${rect.top}px`,
      left: `${rect.left}px`,
      width: `${rect.width}px`,
      height: `${rect.height}px`,
      zIndex: 60,
      pointerEvents: 'auto'
    };
  }, 10);
});

const maincolorMap = {
  'color-v2-blue': '#1777FF',
  'color-v2-indigo': '#5A54F9',
  'color-v2-fuchsia': '#9E339F',
  'color-v2-purple': '#9030DD',
  'color-v2-pink': '#ED4292',
  'color-v2-red': '#E0282E',
  'color-v2-orange': '#F4801B',
  'color-v2-yellow': '#F2BD27',
  'color-v2-green': '#02B96B',
  'color-v2-teal': '#00BEA4',
}

onBeforeUnmount(() => {
  clearInterval(ghostCheckTimer);
});
</script>

<template>
  <draggable
    v-model="homepageSetting.content"
    :group="{ name: 'components', put: true, pull: false }"
    item-key="id"
    ghost-class="marketing-theme-ghost-hidden"
    @add="onAdd"
  >
    <template #item="{ element, index }">
      <div class="flex flex-col">
        <component
            :ref="el => itemRefs[index] = el"
            :is="componentMap[element.type]"
            v-bind="{
            index: index,
            selectedIndex: selectedIndex,
            content: element,
            contentLength: homepageSetting.content.length,
            color: maincolorMap[homepageSetting.maincolor],
            goods: homepageSetting.goods,
            synchronizationNav: synchronizationNav,
            synchronizationFriendlyLink: synchronizationFriendlyLink,
            synchronizationQualifications: synchronizationQualifications,
          }"
            @edit="onEdit" @up="onUp" @down="onDown" @remove="onRemove"
        />
        <Placeholder v-if="showPlaceholder && willInsertIndex === -1 && homepageSetting.content.length - 1 !== index"/>
        <div :style="placeholderStyle">
          <Placeholder />
        </div>
      </div>
    </template>
  </draggable>
</template>
