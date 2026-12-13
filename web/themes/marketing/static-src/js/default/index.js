$('body').on('click', '.js-course-category-tab', function () {
  var $tab = $(this);
  var categoryId = $tab.data('id');
  var roleIndex = $tab.data('index');
  $.get(`/theme/marketing/courses?categoryId=${categoryId}&index=${roleIndex}`, function (html) {
    $('#course-' + roleIndex + '-role-container').replaceWith(html)
  })
})

$('body').on('click', '.js-open-course-category-tab', function () {
  var $tab = $(this);
  var categoryId = $tab.data('id');
  var roleIndex = $tab.data('index');
  $.get(`/theme/marketing/openCourses?categoryId=${categoryId}&index=${roleIndex}`, function (html) {
    $('#open-course-' + roleIndex + '-role-container').replaceWith(html)
  })
})

$('body').on('click', '.js-classroom-category-tab', function () {
  var $tab = $(this);
  var categoryId = $tab.data('id');
  var roleIndex = $tab.data('index');
  $.get(`/theme/marketing/classrooms?categoryId=${categoryId}&index=${roleIndex}`, function (html) {
    $('#classroom-' + roleIndex + '-role-container').replaceWith(html)
  })
})

$('body').on('click', '.js-item-bank-exercise-category-tab', function () {
  var $tab = $(this);
  var categoryId = $tab.data('id');
  var roleIndex = $tab.data('index');
  $.get(`/theme/marketing/itemBankExercise?categoryId=${categoryId}&index=${roleIndex}`, function (html) {
    $('#item-bank-exercise-' + roleIndex + '-role-container').replaceWith(html)
  })
})

var hideTimeout = null;
$('body')
  .on('mouseenter', '.js-banner-category-item', function () {
    var $item = $(this);
    var roleIndex = $item.data('roleIndex');
    var itemIndex = $item.data('itemIndex');
    var childrenLength = $item.data('childrenLength')
    if (hideTimeout) {
      clearTimeout(hideTimeout);
      hideTimeout = null;
    }

    $('#banner-' + roleIndex + '-role-container').find('.js-banner-category-detail-page').css('display', 'none');
    $('#banner-' + roleIndex + '-role-container').find('.js-banner-category-item-detail').css('display', 'none')

    if (childrenLength === 0) return;

    $('#banner-' + roleIndex + '-role-container').find('.js-banner-category-detail-page').css('display', 'flex')
    $('#banner-' + roleIndex + '-role-container').find('.js-banner-category-item-detail').css('display', 'none')
    $('#banner-' + roleIndex + '-role-container').find('.js-banner-category-item-detail').eq(itemIndex).css('display', 'flex');
  })
  .on('mouseleave', '.js-banner-category-item', function () {
    var $item = $(this);
    var roleIndex = $item.data('roleIndex');
    hideTimeout = setTimeout(function() {
      $('#banner-' + roleIndex + '-role-container').find('.js-banner-category-detail-page').css('display', 'none');
      $('#banner-' + roleIndex + '-role-container').find('.js-banner-category-item-detail').css('display', 'none')
    }, 200);
  })

$('body')
  .on('mouseenter', '.js-banner-category-detail-page', function () {
    var $item = $(this);
    var roleIndex = $item.data('roleIndex');
    if (hideTimeout) {
      clearTimeout(hideTimeout);
      hideTimeout = null;
    }
    $('#banner-' + roleIndex + '-role-container').find('.js-banner-category-detail-page').css('display', 'flex')
  })
  .on('mouseleave', '.js-banner-category-detail-page', function () {
    var $item = $(this);
    var roleIndex = $item.data('roleIndex');
    hideTimeout = setTimeout(function() {
      $('#banner-' + roleIndex + '-role-container').find('.js-banner-category-detail-page').css('display', 'none');
      $('#banner-' + roleIndex + '-role-container').find('.js-banner-category-item-detail').css('display', 'none')
    }, 200);
  })

let teacherRoleConfig = [];
function initTeacherRole() {
  $('[id^="teacher-"][id$="-role-container"]').each(function() {
    teacherRoleConfig.push({
      roleIndex: $(this).data('index'),
      teacherCount: $(this).data('teacherCount'),
      currentIndex: 0,
      displayStartIndex: 0,
      displayEndIndex: $(this).data('teacherCount') > 6 ? 6 : $(this).data('teacherCount'),
      itemsPerPage: 6,
      interval: 4000,
      timeout: null,
    });
  });
  initTeacherDisplay();
  startAllTeacherCarousels();
}

initTeacherRole();

function initTeacherDisplay() {
  teacherRoleConfig.forEach(config => {
    updateTeacherDisplay(config.roleIndex);
  });
}

function updateTeacherDisplay(roleIndex) {
  const config = teacherRoleConfig.find(c => c.roleIndex === roleIndex);
  if (!config) return;

  const container = $(`#teacher-${roleIndex}-role-container`);
  const teacherAvatars = container.find('.js-teacher-avatar');
  const teacherNames = container.find('.js-teacher-name');
  const teacherIntroduces = container.find('.js-teacher-introduce');
  const prevBtn = container.find('.js-prev-btn');
  const nextBtn = container.find('.js-next-btn');

  teacherAvatars.hide();
  teacherNames.hide();
  teacherIntroduces.hide();
  prevBtn.hide();
  nextBtn.hide();

  teacherAvatars.eq(config.currentIndex).show();
  teacherNames.eq(config.currentIndex).css('display', 'flex');
  teacherIntroduces.eq(config.currentIndex).show();
  if (config.teacherCount >= 6) {
    prevBtn.css('display', 'flex');
    nextBtn.css('display', 'flex');
  }

  updateTeacherIndicator(roleIndex, config);
}

function updateTeacherIndicator(roleIndex, config) {
  const container = $(`#teacher-${roleIndex}-role-container`);

  const teacherIndicators = container.find('.js-teacher-indicator');

  teacherIndicators.hide();

  for (let i = config.displayStartIndex; i < config.displayEndIndex && i < teacherIndicators.length; i++) {
    teacherIndicators.eq(i).show();
  }

  teacherIndicators.removeClass('active');
  teacherIndicators.eq(config.currentIndex).addClass('active');
}

function startAllTeacherCarousels() {
  teacherRoleConfig.forEach(config => {
    startTeacherCarousel(config.roleIndex);
  });
}

function startTeacherCarousel(roleIndex) {
  const config = teacherRoleConfig.find(c => c.roleIndex === roleIndex);
  if (!config) return;

  stopTeacherCarousel(roleIndex);

  config.timeout = setTimeout(() => {
    nextTeacher(roleIndex);
  }, config.interval);
}

function stopTeacherCarousel(roleIndex) {
  const config = teacherRoleConfig.find(c => c.roleIndex === roleIndex);
  if (!config || !config.timeout) return;

  clearTimeout(config.timeout);
  config.timeout = null;
}

function nextTeacher(roleIndex) {
  const config = teacherRoleConfig.find(c => c.roleIndex === roleIndex);
  if (!config) return;

  stopTeacherCarousel(roleIndex);
  startTeacherCarousel(roleIndex);

  config.currentIndex = (config.currentIndex + 1) % config.teacherCount;
  changeDisplayIndex(roleIndex);
  updateTeacherDisplay(roleIndex);
}

function prevTeacher(roleIndex) {
  const config = teacherRoleConfig.find(c => c.roleIndex === roleIndex);
  if (!config) return;

  stopTeacherCarousel(roleIndex);
  startTeacherCarousel(roleIndex);

  config.currentIndex = (config.currentIndex - 1 + config.teacherCount) % config.teacherCount;
  changeDisplayIndex(roleIndex);
  updateTeacherDisplay(roleIndex);
}

function switchTeacher(roleIndex, teacherIndex) {
  const config = teacherRoleConfig.find(c => c.roleIndex === roleIndex);
  if (!config) return;

  config.currentIndex = teacherIndex;
  changeDisplayIndex(roleIndex);
  updateTeacherDisplay(roleIndex);
}

function onMouseenterTeacherIntroduce(roleIndex, teacherIndex) {
  stopTeacherCarousel(roleIndex);
  switchTeacher(roleIndex, teacherIndex)
}

function onMouseLeaveTeacherIntroduce(roleIndex) {
  startTeacherCarousel(roleIndex);
}

function changeDisplayIndex(roleIndex) {
  const config = teacherRoleConfig.find(c => c.roleIndex === roleIndex);
  if (!config) return;

  const currentPageIndex = Math.floor(config.currentIndex / config.itemsPerPage);
  config.displayStartIndex = currentPageIndex * config.itemsPerPage;
  config.displayEndIndex = Math.min(config.teacherCount, config.displayStartIndex + config.itemsPerPage);

  updateTeacherDisplay(roleIndex);
}

$('body').on('click', '.js-prev-btn', function () {
  var $tab = $(this);
  var roleIndex = $tab.data('index');
  prevTeacher(roleIndex);
})

$('body').on('click', '.js-next-btn', function () {
  var $tab = $(this);
  var roleIndex = $tab.data('index');
  nextTeacher(roleIndex);
})

$('body')
  .on('mouseenter', '.js-teacher-indicator', function () {
    var $introduce = $(this);
    var roleIndex = $introduce.data('index');
    var teacherIndex = $introduce.data('teacherIndex');
    onMouseenterTeacherIntroduce(roleIndex, teacherIndex);
  })
  .on('mouseleave', '.js-teacher-indicator', function () {
    var $introduce = $(this);
    var roleIndex = $introduce.data('index');
    onMouseLeaveTeacherIntroduce(roleIndex)
  })

function initDiscountCountdowns() {
  $('.mt-cover__discount').each(function() {
    const $element = $(this);
    const endTime = parseInt($element.data('endtime'));
    if (!endTime) return;

    function update() {
      const now = Math.floor(Date.now() / 1000);
      const diff = endTime - now;

      if (diff <= 0) {
        $element.hide();
        clearInterval(timer);
        return;
      }

      const days = Math.floor(diff / (24 * 60 * 60));
      const hours = Math.floor((diff % (24 * 60 * 60)) / (60 * 60));
      const minutes = Math.floor((diff % (60 * 60)) / 60);
      const seconds = Math.floor(diff % 60);

      const formatNumber = (num) => num.toString().padStart(2, '0');

      $element.find('[data-type="days"]').text(days);
      $element.find('[data-type="hours"]').text(formatNumber(hours));
      $element.find('[data-type="minutes"]').text(formatNumber(minutes));
      $element.find('[data-type="seconds"]').text(formatNumber(seconds));
    }

    update();
    const timer = setInterval(update, 1000);
    $element.data('timer', timer);
  });
}

initDiscountCountdowns();
