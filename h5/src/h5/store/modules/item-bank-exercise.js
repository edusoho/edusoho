import Api from '@/api';
import * as types from '../mutation-types';

const state = {
  ItemBankExercise: {},
  ItemBankModules: null,
  searchItemBankList: {
    selectedData: {},
    courseList: [],
    paging: {},
  },
  reviews: null,
  readStates: { detail: null, modules: null, reviews: null },
};

const mutations = {
  [types.SET_ITEM_BANK_EXERCISE](currentState, data) {
    currentState.ItemBankExercise = data;
  },
  [types.SET_ITEM_BANK_MODULES](currentState, data) {
    currentState.ItemBankModules = data;
  },
  [types.SET_ITEMBANKLIST](currentState, data) {
    currentState.searchItemBankList = data || {};
  },
  [types.CHANGE_ITEMBANK_JOINSTATUS](currentState, data) {
    currentState.ItemBankExercise.isMember = data;
  },
  [types.GET_ITEMBANK_REVIEWS](currentState, data) {
    currentState.reviews = data || [];
  },
  [types.SET_ITEM_BANK_READ_STATE](currentState, { name, ...read }) {
    currentState.readStates[name] = read;
  },
};

const readResultMutations = {
  detail: types.SET_ITEM_BANK_EXERCISE,
  modules: types.SET_ITEM_BANK_MODULES,
  reviews: types.GET_ITEMBANK_REVIEWS,
};

function beginRead(state, commit, name, id) {
  const entityId = Number(id);
  const previousRead = state.readStates[name];
  const requestId = previousRead ? previousRead.requestId + 1 : 1;
  commit(types.SET_ITEM_BANK_READ_STATE, { name, entityId, requestId, status: 'pending' });

  return (status, result) => {
    if (state.readStates[name].requestId !== requestId) return;
    if (status !== 'error') commit(readResultMutations[name], result);
    commit(types.SET_ITEM_BANK_READ_STATE, { name, entityId, requestId, status });
  };
}

export function getItemBankReadStatus(read, entityId) {
  return read && read.entityId === Number(entityId) ? read.status : 'pending';
}

const actions = {
  setItemBankExercise({ state, commit }, id) {
    const query = { id };
    const finishRead = beginRead(state, commit, 'detail', id);
    Api.getItemBankExercise({ query })
      .then(res => {
        finishRead(res && Object.keys(res).length ? 'ready' : 'empty', res);
      })
      .catch(err => {
        finishRead('error');
        console.log(err);
      });
  },
  getDirectoryModules({ state, commit }, id) {
    const query = { id };
    commit(types.SET_ITEM_BANK_MODULES, null);
    const finishRead = beginRead(state, commit, 'modules', id);
    return new Promise((resolve, reject) => {
      Api.getItemBankModules({ query })
        .then(res => {
          resolve(res);
          finishRead(res && res.length ? 'ready' : 'empty', res);
        })
        .catch(err => {
          reject(err);
          finishRead('error');
          console.log(err);
        });
    });
  },
  setItemBankList({ commit }, data) {
    commit(types.SET_ITEMBANKLIST, data);
  },
  getDataItemBankReviews({ state, commit }, { targetId, targetType }) {
    const params = { targetId, targetType };
    const finishRead = beginRead(state, commit, 'reviews', targetId);
    Api.getBankReviews({ params })
      .then(res => {
        finishRead(res.data && res.data.length ? 'ready' : 'empty', res.data);
      })
      .catch(err => {
        finishRead('error');
        console.log(err);
      });
  },
};

export default {
  namespaced: true,
  state,
  actions,
  mutations,
};
