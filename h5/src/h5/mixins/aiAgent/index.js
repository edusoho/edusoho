export default {
  methods: {
    initAIAgentSdk(token, chatMetaData, bottom, right, draggable = false) {
      const {
        assistantName = '小知老师',
        assistantAvatar = `${window.location.origin}/static-dist/app/img/ai-agent/default-avatar.png`,
        ...chatMetadata
      } = chatMetaData;
      const sdk = new window.AgentSDK({
        token: token,
        uiIframeSrc: `${window.location.origin}/static-dist/libs/agent-web-sdk/1.2.7/ui/index.html`,
        apiBaseUrl: this.$store.state.developerSettings.aiApiServer,
        bottom: bottom,
        right: right,
        draggable: draggable,
        assistantName: assistantName,
        assistantAvatar: assistantAvatar,
      });
      chatMetadata.workerUrl = `${window.location.origin}/agent_worker`;
      sdk.setChatMetadata(chatMetadata);
      sdk.on('clickLink', (data) => {
        const regex = /\/course\/(\d+)\/task\/(\d+)/;
        const matches = data.match(regex);
        if (matches) {
          const courseId = matches[1];
          const taskId = matches[2];
          if (this.$route.name !== 'course') {
            this.$router.push({
              name: 'course',
              params: {
                id: courseId
              }
            })
            this.$nextTick(() => {
              const taskElement = document.getElementById(taskId)
              taskElement.click();
            })
          } else {
            sdk.hideIframe();
            const taskElement = document.getElementById(taskId)
            taskElement.click();
          }
        } else {
          window.open(data, '_blank');
        }
      });
      window.aiAgentSdk = sdk;
      return sdk;
    },
  },
};
