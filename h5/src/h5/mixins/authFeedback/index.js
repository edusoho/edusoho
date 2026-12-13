import ELoadingState from '&/components/e-loading-state/e-loading-state.vue';

export default {
  components: { ELoadingState },
  data() {
    return {
      configReadStates: {},
      authFeedbackState: 'idle',
      authFeedbackError: '',
      authFeedbackRequestId: 0,
      codeRequestsPending: 0,
    };
  },
  computed: {
    configReadState() {
      const states = Object.values(this.configReadStates);
      if (states.includes('pending')) return 'pending';
      if (states.includes('error')) return 'error';
      return 'ready';
    },
    authDisplayState() {
      if (this.loginTransitionState !== 'idle') return this.loginTransitionState;
      return this.authFeedbackState === 'idle' ? 'ready' : this.authFeedbackState;
    },
    authDisplayError() {
      return this.loginTransitionState === 'error' ? this.$t('loading.readFailed') : this.authFeedbackError;
    },
  },
  methods: {
    setConfigReadState(section, status) {
      this.$set(this.configReadStates, section, status);
    },
    startAuthFeedback() {
      const id = ++this.authFeedbackRequestId;
      if (this.loginTransitionState === 'error') this.loginTransitionState = 'idle';
      this.authFeedbackState = 'pending';
      this.authFeedbackError = '';
      return (status = 'idle', errorText = '') => {
        if (id !== this.authFeedbackRequestId) return;
        this.authFeedbackState = status;
        this.authFeedbackError = errorText;
      };
    },
  },
};
