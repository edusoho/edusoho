<script setup>
const props = defineProps({
  loginHref: String,
  registerHref: String,
});
</script>

<template>
  <div class="px-12 bg-[rgba(0,190,164,0.05)] font-normal text-[16px] leading-[40px] text-[#00BEA4] rounded-20"><a :href="loginHref">登录</a> / <a :href="registerHref">注册</a></div>
</template>
