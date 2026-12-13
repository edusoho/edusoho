import {goto, open} from '../../common';

export function openUrl(mode ,url) {
  if (mode === 'edit') {
    return
  }
  open(url);
}

export function gotoUrl(mode ,url) {
  if (mode === 'edit') {
    return
  }
  goto(url);
}

export function isStringArray(arr) {
  return arr.length > 0 && arr.every(item => typeof item === 'string');
}

export function isObjectArray(arr) {
  return arr.length > 0 && arr.every(item =>
    typeof item === 'object' && item !== null && !Array.isArray(item)
  );
}

export function flattenCategories(categories) {
  return categories.flatMap(item => [
    { value: item.id, label: item.name },
    ...(item.children ? flattenCategories(item.children) : [])
  ]);
}

export function initDisplayedCategories(contentCategory, currentCategories) {
  if (isStringArray(contentCategory)) {
    return contentCategory.map(id => {
      const foundCategory = currentCategories.find(category => category.value === id);
      return {
        label: foundCategory ? foundCategory.label : '',
        value: id,
      };
    }).filter(item => item.label !== '');
  } else if (isObjectArray(contentCategory)) {
    return  contentCategory.map(item => {
      const foundCategory = currentCategories.find(category => category.value === item.value);
      return {
        label: foundCategory ? foundCategory.label : '',
        value: item.value,
      };
    }).filter(item => item.label !== '');
  }
  return [];
}
