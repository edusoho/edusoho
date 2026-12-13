import Api from '@/api';
import { isRetryableRead, redirectsToLogin } from '@/utils/goods-loading';
import * as types from '../mutation-types';

const state = {
  selectedPlanId: 0,
  joinStatus: false, // 当前计划是否已加入学习
  sourceType: 'img', //
  details: {},
  taskId: 0, // 任务id
  courseLessons: [], // 课程中所有任务
  nextStudy: {}, // 下一次学习
  OptimizationCourseLessons: [], // 优化后的课程中所有任务
  allTask: {},
  taskStatus: '', // 当前task任务完成情况
  searchCourseList: {
    selectedData: {},
    courseList: [],
    paging: {},
  },
  currentJoin: false, // 课程加入后是否采集用户信息
};

const hasJoinedCourse = course => course.member;

const mutations = {
  [types.GET_COURSE_LESSONS](currentState, payload) {
    currentState.courseLessons = payload;
  },
  [types.GET_OPTIMIZATION_COURSE_LESSONS](currentState, payload) {
    currentState.OptimizationCourseLessons = payload;
  },
  [types.GET_NEXT_STUDY](currentState, payload) {
    currentState.nextStudy = payload;
  },
  [types.GET_COURSE_DETAIL](currentState, payload) {
    currentState.selectedPlanId = payload.id;
    currentState.details = payload;
    currentState.joinStatus = hasJoinedCourse(payload);
    currentState.sourceType = 'img';
  },
  [types.JOIN_COURSE](currentState) {
    currentState.joinStatus = true;
  },
  [types.SET_SOURCETYPE](currentState, payload) {
    currentState.sourceType = payload.sourceType || 'img';
    currentState.taskId = payload.taskId;
  },
  [types.SET_TASK_SATUS](currentState, payload) {
    currentState.taskStatus = payload;
  },
  [types.UPDATE_PROGRESS](currentState, payload) {
    currentState.details.progress = currentState.details.progress ?? {};
    currentState.details.progress.percent = payload;
  },
  [types.SET_ALL_TASK](currentState, payload) {
    currentState.allTask = payload;
  },
  [types.SET_COURSELIST](currentState, data) {
    currentState.searchCourseList = data || {};
  },
  [types.SET_CURRENT_JOIN_COURSE](currentState, payload) {
    currentState.currentJoin = payload;
  },
};

const courseReads = {
  flat: ['getCourseLessons', types.GET_COURSE_LESSONS],
  tree: ['getOptimizationCourseLessons', types.GET_OPTIMIZATION_COURSE_LESSONS],
  detail: ['getCourseDetail', types.GET_COURSE_DETAIL],
};

// Each goods plan owns its in-flight reads, including its one legacy fallback.
// Retrying a failed read reuses the other two results and their original order.
function progressiveCourse(commit, { courseId, fromGoodsId, progressive }, parts) {
  const { requests, isCurrent, onPart } = progressive;
  const results = progressive.results || (progressive.results = {});
  return Promise.all(parts.map(part => {
    if (requests[part]) return requests[part];
    const [method] = courseReads[part];
    const options = { query: { courseId } };
    if (part === 'detail') options.params = fromGoodsId ? { fromGoodsId } : {};
    onPart(part, 'pending');
    requests[part] = Api[method](options).then(data => {
      results[part] = data;
      if (isCurrent()) {
        // Preview/learning pages reuse the shared cache as one complete course.
        // Local regions can render first, but the cache must keep that contract.
        if (Object.keys(courseReads).every(name => Object.prototype.hasOwnProperty.call(results, name))) {
          Object.keys(courseReads).forEach(name => commit(courseReads[name][1], results[name]));
        }
        onPart(part, 'ready', data);
      }
      return data;
    }, error => {
      if (isRetryableRead(error)) delete requests[part];
      if (isCurrent()) onPart(part, 'error', null, error);
      throw error;
    });
    return requests[part];
  }));
}

const actions = {
  async getCourseLessons({ dispatch, commit }, { courseId, fromGoodsId, progressive }) {
    if (progressive) {
      const payload = { courseId, fromGoodsId, progressive };
      try {
        await dispatch('getNextStudy', { courseId, progressive });
      } catch (error) {
        if (!progressive.isCurrent()) return;
        if (redirectsToLogin(error)) {
          progressive.onPart('detail', 'error', null, error);
          throw error;
        }
        commit(types.GET_NEXT_STUDY, {});
        // Legacy fallback when the next task cannot be read.
        const result = await dispatch('getCourse', payload);
        return result[2];
      }
      if (!progressive.isCurrent()) return;
      try {
        const result = await dispatch('getCourse', payload);
        return result[2];
      } catch (error) {
        if (!progressive.isCurrent() || !isRetryableRead(error)) throw error;
        const result = await dispatch('getCourse', payload);
        return result[2];
      }
    }
    let s;
    try {
      await dispatch('getNextStudy', { courseId });
      s = await dispatch('getCourse', { courseId, fromGoodsId });
    } catch (e) {
      s = await dispatch('getCourse', { courseId, fromGoodsId });
    }
    return s[2];
  },
  getCourse({ commit }, { courseId, fromGoodsId, progressive, parts }) {
    if (progressive) {
      return progressiveCourse(commit, { courseId, fromGoodsId, progressive }, parts || Object.keys(courseReads));
    }
    const query = { courseId };
    const params = fromGoodsId ? { fromGoodsId } : {};
    commit('UPDATE_LOADING_STATUS', true, { root: true }); // -> 'someMutation'
    return Promise.all([
      Api.getCourseLessons({ query }),
      Api.getOptimizationCourseLessons({ query }),
      Api.getCourseDetail({ query, params }),
    ]).then(([coursePlan, OptimizationCoursePlan, courseDetail]) => {
      commit(types.GET_COURSE_LESSONS, coursePlan);
      commit(types.GET_OPTIMIZATION_COURSE_LESSONS, OptimizationCoursePlan);
      commit(types.GET_COURSE_DETAIL, courseDetail);
      commit('UPDATE_LOADING_STATUS', false, { root: true }); // -> 'someMutation'
      return [coursePlan, OptimizationCoursePlan, courseDetail];
    });
  },
  getBeforeCourse({ commit }, { courseId }) {
    const query = { courseId };
    return Promise.all([Api.getCourseLessons({ query })]).then(
      ([coursePlan]) => {
        commit(types.GET_COURSE_LESSONS, coursePlan);
        return [coursePlan];
      },
    );
  },
  getAfterCourse({ commit }, { courseId }) {
    const query = { courseId };
    return Promise.all([Api.getOptimizationCourseLessons({ query })]).then(
      ([OptimizationCoursePlan]) => {
        commit(types.GET_OPTIMIZATION_COURSE_LESSONS, OptimizationCoursePlan);
        // dispatch('getNextStudy', { courseId });
        return [OptimizationCoursePlan];
      },
    );
  },
  getCourseDetail({ commit }, { courseId, fromGoodsId }) {
    const query = { courseId };
    const params = fromGoodsId ? { fromGoodsId } : {};
    return Promise.all([Api.getCourseDetail({ query, params })]).then(
      ([courseDetail]) => {
        commit(types.GET_COURSE_DETAIL, courseDetail);
        return courseDetail;
      },
    );
  },
  getNextStudy({ commit }, { courseId, progressive }) {
    const query = { courseId };
    return Promise.all([Api.getNextStudy({ query })]).then(([nextStudy]) => {
      if (!progressive || progressive.isCurrent()) {
        commit(types.GET_NEXT_STUDY, nextStudy);
        if (progressive && progressive.onNextStudy) progressive.onNextStudy(nextStudy);
      }
      return [nextStudy];
    });
  },
  joinCourse({ commit }, { id }) {
    return Api.joinCourse({
      query: {
        id,
      },
    }).then(res => {
      // 返回空对象，表示加入失败，需要去创建订单购买
      if (!(Object.keys(res).length === 0)) {
        commit(types.JOIN_COURSE, res);
        commit(types.SET_CURRENT_JOIN_COURSE, true);
      }
      return res;
    });
  },
  // eslint-disable-next-line no-unused-vars
  handExamdo({ commit }, datas) {
    // eslint-disable-next-line prefer-const
    let { answer, resultId, beginTime, endTime, userId, courseId } = { ...datas };
    beginTime *= 1000;
    let used_time = Math.ceil((endTime - beginTime) / 1000);

    // 如果是不限时间限制，使用时间在本地有记录，如果有时间限制，使用时间在本地无记录
    const localuseTime = `${userId}-${resultId}-usedTime`;
    if (localStorage.getItem(localuseTime)) {
      used_time = localStorage.getItem(localuseTime);
    }

    return new Promise((resolve, reject) => {
      Api.handExam({
        data: {
          data: answer,
          resultId,
          used_time,
          courseId
        },
      })
        .then(res => {
          localStorage.removeItem(`${userId}-${resultId}`);
          localStorage.removeItem(`${userId}-${resultId}-time`);
          resolve(res);
        })
        .catch(err => {
          reject(err);
        });
    });
  },
 // eslint-disable-next-line no-unused-vars
 saveAnswerdo({ commit }, data) {
  return new Promise((resolve, reject) => {
    Api.saveAnswerdo({
      query: {
        resultId: data.resultId
      },
      hideLoading: true,
      data
    }).then(res => {
      resolve(res)
    }).catch(err => {
      reject(err)
    })
  })
},
  // eslint-disable-next-line no-unused-vars
  handHomeworkdo({ commit }, datas) {
    // eslint-disable-next-line prefer-const
    let { answer, homeworkResultId, homeworkId, userId, courseId } = { ...datas };

    // 时间取localstorge存储时间，默认值为0
    const localuseTime = `homework-${userId}-${homeworkResultId}-usedTime`;
    const usedTime = Number(localStorage.getItem(localuseTime)) || 0;

    return new Promise((resolve, reject) => {
      Api.handHomework({
        query: {
          homeworkId,
          homeworkResultId,
        },
        data: {
          data: answer,
          courseId,
          usedTime,
        },
      })
        .then(res => {
          localStorage.removeItem(`homework-${userId}-${homeworkResultId}`);
          localStorage.removeItem(localuseTime);
          resolve(res);
        })
        .catch(err => {
          reject(err);
        });
    });
  },
  // eslint-disable-next-line no-unused-vars
  handExercisedo({ commit }, datas) {
    // eslint-disable-next-line prefer-const
    let { answer, exerciseResultId, exerciseId, userId, courseId } = { ...datas };

    // 时间取localstorge存储时间，默认值为0
    const localuseTime = `exercise-${userId}-${exerciseResultId}-usedTime`;
    const usedTime = Number(localStorage.getItem(localuseTime)) || 0;

    return new Promise((resolve, reject) => {
      Api.handExercise({
        query: {
          exerciseId,
          exerciseResultId,
        },
        data: {
          data: answer,
          courseId,
          usedTime,
        },
      })
        .then(res => {
          localStorage.removeItem(`exercise-${userId}-${exerciseResultId}`);
          localStorage.removeItem(localuseTime);
          resolve(res);
        })
        .catch(err => {
          reject(err);
        });
    });
  },
  setCourseList({ commit }, data) {
    commit(types.SET_COURSELIST, data);
  },
};

export default {
  namespaced: true,
  state,
  actions,
  mutations,
};
