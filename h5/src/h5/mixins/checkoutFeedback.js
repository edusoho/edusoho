const feedbackLabels = {
  reading: 'checkoutLoading.readingOrder',
  preparing: 'checkoutLoading.preparingPayment',
  processing: 'checkoutLoading.processingPayment',
  returning: 'checkoutLoading.returning',
};

export default {
  data() {
    return { paymentFeedbackStage: null };
  },
  computed: {
    paymentFeedbackText() {
      const label = feedbackLabels[this.paymentFeedbackStage];
      return label ? this.$t(label) : '';
    },
  },
  mounted() {
    window.addEventListener('pageshow', this.restoreCheckoutFeedback);
  },
  beforeDestroy() {
    window.removeEventListener('pageshow', this.restoreCheckoutFeedback);
  },
  methods: {
    restoreCheckoutFeedback(event) {
      // External payment may return to the same cached document after cancellation.
      if (event.persisted && ['preparing', 'returning'].includes(this.paymentFeedbackStage)) {
        this.paymentFeedbackStage = null;
      }
    },
  },
};
