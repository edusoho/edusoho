const assert = require('chai').assert;
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const jquerySource = fs.readFileSync(require.resolve('jquery'), 'utf8');
const momentSource = fs.readFileSync(require.resolve('moment'), 'utf8');
const fullcalendarSource = fs.readFileSync(
  path.resolve('node_modules/es-fullcalendar/dist/fullcalendar.js'),
  'utf8'
);

const calendarHtml =
  '<!doctype html><html><body>' +
  '<div class="js-calendar" id="calendar"></div>' +
  '<div id="todayDateStr" class="hidden">2026-10-29 18:30:00</div>' +
  '</body></html>';

const sameDayEvents = [
  { title: '课程', startTime: '2026-10-29 11:55:00', endTime: '2026-10-29 12:05:00', date: '4' },
  { title: '课程', startTime: '2026-10-29 14:00:00', endTime: '2026-10-29 14:40:00', date: '4' },
  { title: '课程', startTime: '2026-10-29 22:00:00', endTime: '2026-10-29 23:00:00', date: '4' },
];

const eventHtml =
  '<a class="fc-time-grid-event">' +
  '<div class="fc-content"><div class="fc-time"></div><div class="fc-title"></div></div>' +
  '<div class="fc-bg"/>' +
  '</a>';

describe('teaching calendar event html', function() {
  let dom;
  let window;
  let $;

  before(function() {
    dom = new JSDOM(calendarHtml, { url: 'https://calendar.test/', runScripts: 'outside-only' });
    window = dom.window;
    window.eval(jquerySource);
    window.eval(momentSource);
    window.eval(fullcalendarSource);
    window.cd = { loading: () => '<div class="cd-loading"></div>' };

    $ = window.jQuery;
    global.window = window;
    global.document = window.document;
    global.$ = $;
    global.jQuery = $;
    global.moment = window.moment;
    global.cd = window.cd;

    // 日历组件加载时会恢复 jQuery 的自闭合标签补全
    require('app/common/calendar/custom-full-calendar');
  });

  after(function() {
    if (dom) {
      dom.window.close();
    }
  });

  it('keeps the self-closing tag expansion FullCalendar 3.x relies on', function() {
    assert.equal($.htmlPrefilter('<div class="fc-bg"/>'), '<div class="fc-bg"></div>');
    assert.equal(
      $.htmlPrefilter('<div class="fc-resizer fc-end-resizer" />'),
      '<div class="fc-resizer fc-end-resizer" ></div>'
    );
  });

  it('parses one root element per event instead of nesting them into the previous .fc-bg', function() {
    const nodes = $(eventHtml + eventHtml + eventHtml);

    assert.lengthOf(nodes, sameDayEvents.length);
    assert.lengthOf(nodes.filter('.fc-time-grid-event'), sameDayEvents.length);
    assert.lengthOf(nodes.find('.fc-bg .fc-time-grid-event'), 0);
  });

  it('renders every event of the day as a direct child of its column container', function(done) {
    const CustomFullCalendar = require('app/common/calendar/custom-full-calendar').default;

    new CustomFullCalendar({
      calendarContainer: '#calendar',
      dataApi: () => Promise.resolve(sameDayEvents),
      attrs: { title: 'title', start: 'startTime', end: 'endTime' },
      dateParams: { start: 'startTime_GE', end: 'endTime_LT' },
      currentTime: $('#todayDateStr').html(),
      components: [],
      defaultView: 'agendaWeek',
      locale: 'en',
    });

    setTimeout(function() {
      try {
        const containers = $('.fc-time-grid .fc-event-container').filter(function() {
          return $(this).children().length > 0;
        });

        assert.lengthOf(containers, 1);
        assert.lengthOf(containers.children('.fc-time-grid-event'), sameDayEvents.length);
        assert.lengthOf(containers.find('.fc-bg .fc-time-grid-event'), 0);
        done();
      } catch (e) {
        done(e);
      }
    }, 100);
  });
});
