import MaterialLibChoose from './base/materiallib-choose';
import VideoImport from './base/import-video';
import CourseFileChoose from './base/coursefile-choose';
import UploadChooser from './base/upload-chooser';
import Emitter from 'component-emitter';

class FileChooser extends Emitter{
  constructor(options) {
    super();
    this.init();
  }

  init() {
    this.initTab();
    this.initFileChooser();
  }

  initTab() {
    $('#material a').click(function (e) {
      e.preventDefault();
      let $this = $(this);
      $this.find('[type="radio"]').prop('checked', 'checked');
      $this.closest('li').siblings('li').find('[type="radio"]').prop('checked', false);
      $this.tab('show');
    });

    if($('.js-import-video').data('link')){
      $('.js-import-video').click();
    }
  }

  initFileChooser() {
    console.info('[file-chooser] init', {
      uploadPanelLength: $('#chooser-upload-panel').length,
      materialPanelLength: $('#chooser-material-panel').length,
      coursePanelLength: $('#chooser-course-panel').length,
      hasSelect2: Boolean($.fn && $.fn.select2),
    });

    this.materialLibChoose = new MaterialLibChoose($('#chooser-material-panel'));
    this.courseFileChoose = new CourseFileChoose($('#chooser-course-panel'));
    this.videoImport = new VideoImport($('#import-video-panel'));
    this.uploader = new UploadChooser($('#chooser-upload-panel'));

    this.materialLibChoose.on('select', file => this.fileSelect(file));
    this.courseFileChoose.on('select', file => this.fileSelect(file));
    this.videoImport.on('file.select', file => this.fileSelect(file));
    this.uploader.on('select', file => this.fileSelect(file));
    this.uploader.on('start', file => this.emit('start', file));
  }

  fileSelect(file) {
    this.fillTitle(file);
    this.emit('select', file);
  }

  fillTitle(file) {
    const $title = $('#title');
    if ($title.length > 0 && $title.val() === '') {
      $title.val(file.name.replace(`.${file.ext}`, ''));
    }
  }

  static openUI() {
    $('.file-chooser-bar').addClass('hidden');
    $('.file-chooser-main').removeClass('hidden');
  }

  static closeUI() {
    $('.file-chooser-main').addClass('hidden');
    $('.file-chooser-bar').removeClass('hidden');
  }
}

export default FileChooser;
