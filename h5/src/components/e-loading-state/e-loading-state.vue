<template>
  <div
    class="e-loading-state"
    :class="{
      'e-loading-state--ready': status === 'ready',
      'e-loading-state--action-error': status === 'error' && layout === 'action',
      'e-loading-state--action': status === 'pending' && layout === 'action',
    }"
  >
    <div v-if="status === 'pending'" aria-busy="true">
      <div class="e-loading-state__skeleton" aria-hidden="true">
        <div v-if="layout === 'page'" class="e-loading-state__cover" />
        <div v-if="layout === 'action'" class="e-loading-state__action" />
        <div v-else :class="`e-loading-state__rows--${layout}`">
          <div v-for="row in rows" :key="row" class="e-loading-state__row">
            <span class="e-loading-state__line" />
          </div>
        </div>
      </div>
    </div>

    <p
      class="e-loading-state__message"
      :class="{
        'e-loading-state__message--hidden': status === 'pending' && !label && layout !== 'action',
      }"
      role="status"
    >
      {{ feedbackText }}
    </p>
    <button
      v-if="status === 'error' && retryable"
      class="e-loading-state__retry"
      type="button"
      @click="$emit('retry')"
    >
      {{ retryText }}
    </button>
  </div>
</template>

<script>
export default {
  name: 'ELoadingState',
  props: {
    status: {
      type: String,
      default: 'pending',
      validator: value => ['pending', 'ready', 'empty', 'error'].includes(value),
    },
    layout: {
      type: String,
      default: 'text',
      validator: value => ['page', 'text', 'list', 'action'].includes(value),
    },
    rows: {
      type: Number,
      default: 3,
    },
    label: {
      type: String,
      default: '',
    },
    emptyText: {
      type: String,
      default: '',
    },
    errorText: {
      type: String,
      default: '',
    },
    retryable: {
      type: Boolean,
      default: false,
    },
    retryText: {
      type: String,
      default: '重试',
    },
  },
  computed: {
    feedbackText() {
      switch (this.status) {
        case 'pending':
          return this.label || this.$t('toast.loading');
        case 'empty':
          return this.emptyText;
        case 'error':
          return this.errorText;
        default:
          return '';
      }
    },
  },
};
</script>

<style lang="scss" scoped>
.e-loading-state {
  --loading-state-surface: #ebedf0;
  --loading-state-row-height: 12px;
  --loading-state-gap: 12px;
  --loading-state-radius: 4px;
  --loading-state-pulse-duration: 1.6s;

  text-align: center;

  &--action {
    display: grid;
    align-items: center;

    > * {
      grid-area: 1 / 1;
    }

    .e-loading-state__message {
      z-index: 1;
    }
  }

  &--action-error {
    display: flex;
    align-items: center;
    justify-content: space-evenly;

    .e-loading-state__message {
      min-width: 0;
      padding: 0;
    }

    .e-loading-state__retry {
      flex-shrink: 0;
    }
  }

  &__skeleton {
    animation: e-loading-state-pulse var(--loading-state-pulse-duration) ease-in-out infinite;
  }

  &__cover,
  &__line,
  &__action {
    background-color: var(--loading-state-surface);
    border-radius: var(--loading-state-radius);
  }

  &__cover {
    padding-top: 56.25%;
  }

  &__rows--page {
    padding: var(--loading-state-gap) 16px;
  }

  &__row + &__row {
    margin-top: var(--loading-state-gap);
  }

  &__line {
    display: block;
    width: 80%;
    height: var(--loading-state-row-height);
  }

  &__row:nth-child(even) &__line {
    width: 60%;
  }

  &__rows--list &__row {
    display: flex;
    align-items: center;
  }

  &__rows--list &__row::before {
    flex: 0 0 var(--loading-state-row-height);
    height: var(--loading-state-row-height);
    margin-right: var(--loading-state-gap);
    background-color: var(--loading-state-surface);
    border-radius: var(--loading-state-radius);
    content: '';
  }

  &__action {
    min-height: var(--loading-state-action-height, 44px);
  }

  &__message {
    margin: 0;
    padding: 8px 0;
    color: #646566;
  }

  &--ready,
  &__message--hidden {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    white-space: nowrap;
  }

  &__retry {
    min-width: 44px;
    min-height: 44px;
    padding: 0 12px;
    color: darken($primary-color, 20%);
    background-color: transparent;
    border: 1px solid $primary-color;
    border-radius: var(--loading-state-radius);
    cursor: pointer;

    &:focus {
      outline: 2px solid darken($primary-color, 20%);
      outline-offset: 2px;
    }
  }

  @media (prefers-reduced-motion: reduce) {
    &__skeleton {
      animation: none;
    }
  }
}

@keyframes e-loading-state-pulse {
  50% {
    opacity: 0.65;
  }
}
</style>
