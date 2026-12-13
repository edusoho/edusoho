import BaseChart from './base-chart.js';

export default class StudentDetail extends BaseChart{
  constructor($chart) {
    super($chart);
    this.chartEvent();
  }

  chartEvent(){
    let self = this;

    this.$form.find('select').change(function(){
      self.update();
    });

    let $nameSearch = this.$form.find('.js-name-search');
    $nameSearch.on('keypress',function(event){
      if (13 === event.keyCode) {
        self.update();
        return false;
      }
    });

    $nameSearch.next().on('click',function(){
      self.update();
    });

    $(document).off('mouseenter.courseStudentVideoWatch', '.js-video-watch-popover').on('mouseenter.courseStudentVideoWatch', '.js-video-watch-popover', function() {
      self.showVideoWatchPopover($(this));
    });

    $(document).off('mouseleave.courseStudentVideoWatch', '.js-video-watch-popover').on('mouseleave.courseStudentVideoWatch', '.js-video-watch-popover', function() {
      self.hideVideoWatchPopover($(this));
    });

    $(document).off('click.courseStudentVideoWatch').on('click.courseStudentVideoWatch', '.js-video-watch-detail', function(event) {
      event.preventDefault();
      event.stopPropagation();

      let url = $(this).data('watchDetailUrl');
      if (!url) {
        return;
      }

      self.$chart.find('.js-video-watch-popover').popover('hide');
      self.loadVideoWatchModal(url);
    });
  }

  showVideoWatchPopover($item) {
    clearTimeout($item.data('videoWatchPopoverTimer'));
    const popover = $item.popover().data('bs.popover');
    popover.options.whiteList = $.extend(true, {}, $.fn.tooltip.Constructor.DEFAULTS.whiteList);
    popover.options.whiteList.a.push('data-watch-detail-url');
    $item.popover('show');

    let popoverId = $item.attr('aria-describedby');
    if (!popoverId) {
      return;
    }

    let $popover = $('#' + popoverId);
    $popover.off('mouseenter.videoWatch mouseleave.videoWatch')
      .on('mouseenter.videoWatch', () => {
        clearTimeout($item.data('videoWatchPopoverTimer'));
      })
      .on('mouseleave.videoWatch', () => {
        this.hideVideoWatchPopover($item);
      });
  }

  hideVideoWatchPopover($item) {
    clearTimeout($item.data('videoWatchPopoverTimer'));

    let timer = setTimeout(() => {
      $item.popover('hide');
    }, 150);

    $item.data('videoWatchPopoverTimer', timer);
  }

  loadVideoWatchModal(url) {
    let $modal = $('#modal');
    $modal.html('<div class="modal-dialog"><div class="modal-content"><div class="modal-body text-center pvl"><img width="50" height="50" src="/assets/img/default/loading.gif" /></div></div></div>');
    $modal.modal('show');
    $modal.load(url, function() {
      $modal.find('[data-toggle="popover"]').popover();
      $modal.modal('show');
    });
  }

  legendEvent($btn){
    this.$chart.find($btn.data('barClass')).parent().toggleClass('hide');
  }
}
