(function () {
  'use strict';

  // ajaxUrl injected by wp_localize_script in the plugin bootstrap.
  var AJAX_URL = (typeof eecData !== 'undefined') ? eecData.ajaxUrl : '';
  var MONTHS   = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];

  // ---- Global one-time listeners ----

  // Close any open picker panel when clicking outside it.
  document.addEventListener('click', function () {
    document.querySelectorAll('.eec-cal__picker-panel').forEach(function (panel) {
      if (!panel.hidden) {
        panel.hidden = true;
        panel.setAttribute('aria-hidden', 'true');
        var picker = panel.parentElement;
        if (picker) {
          var t = picker.querySelector('.eec-cal__picker-toggle');
          if (t) { t.setAttribute('aria-expanded', 'false'); }
        }
      }
    });
  });

  // Hide all visible popups when the page scrolls.
  window.addEventListener('scroll', function () {
    document.querySelectorAll('.eec-cal__popup--visible').forEach(function (p) {
      p.classList.remove('eec-cal__popup--visible');
      p.setAttribute('aria-hidden', 'true');
    });
  }, { passive: true });

  // ---- AJAX month swap ----

  function switchMonth(calEl, year, month) {
    var monthStr = year + '-' + (month < 10 ? '0' + month : '' + month);
    var listId   = calEl.dataset.listId || '';
    var pageUrl  = window.location.pathname + '?cal_month=' + monthStr;

    // Build FormData from the calendar element's data attributes so the server
    // can re-render with identical widget config.
    var calData = new FormData();
    calData.append('action',           'eec_get_calendar');
    calData.append('cal_month',        monthStr);
    calData.append('cpt',              calEl.dataset.cpt              || 'post');
    calData.append('start_date_field', calEl.dataset.startDateField   || 'event_start_date');
    calData.append('end_date_field',   calEl.dataset.endDateField     || 'event_end_date');
    calData.append('start_time_field', calEl.dataset.startTimeField   || '');
    calData.append('end_time_field',   calEl.dataset.endTimeField     || '');
    calData.append('status_field',     calEl.dataset.statusField      || '');
    calData.append('popup_fields',     calEl.dataset.popupFields      || '[]');
    calData.append('list_id',          listId);

    var listEl   = listId ? document.getElementById(listId) : null;
    var requests = [
      fetch(AJAX_URL, { method: 'POST', body: calData }).then(function (r) { return r.text(); }),
    ];

    // If the event list container exists on this page, fetch the full page in
    // parallel so we can extract and swap the updated list too.
    if (listEl) {
      requests.push(fetch(pageUrl).then(function (r) { return r.text(); }));
    }

    Promise.all(requests)
      .then(function (results) {
        // Swap calendar HTML.
        var tmp = document.createElement('div');
        tmp.innerHTML = results[0].trim();
        var newCal = tmp.querySelector('.eec-cal');
        if (newCal) {
          calEl.parentNode.replaceChild(newCal, calEl);
          history.pushState(null, '', pageUrl);
          initCalendar(newCal);
        }

        // Swap event list HTML if present.
        if (listEl && results[1]) {
          var tmp2 = document.createElement('div');
          tmp2.innerHTML = results[1];
          var newList = tmp2.querySelector('#' + listId);
          if (newList) {
            listEl.parentNode.replaceChild(newList, listEl);
          }
        }
      })
      .catch(function () {
        // Fall back to full page navigation on fetch failure.
        window.location.href = pageUrl;
      });
  }

  // ---- Per-calendar init (called on page load and after each AJAX swap) ----

  function initCalendar(cal) {
    initPicker(cal);
    initInteractions(cal);
  }

  function initPicker(cal) {
    // Direct prev/next month navigation arrows.
    var navPrev = cal.querySelector('.eec-cal__nav-prev');
    var navNext = cal.querySelector('.eec-cal__nav-next');
    if (navPrev) {
      navPrev.addEventListener('click', function () {
        switchMonth(cal, parseInt(navPrev.dataset.year, 10), parseInt(navPrev.dataset.month, 10));
      });
    }
    if (navNext) {
      navNext.addEventListener('click', function () {
        switchMonth(cal, parseInt(navNext.dataset.year, 10), parseInt(navNext.dataset.month, 10));
      });
    }

    var picker = cal.querySelector('.eec-cal__picker');
    if (!picker) { return; }

    var toggle      = picker.querySelector('.eec-cal__picker-toggle');
    var panel       = picker.querySelector('.eec-cal__picker-panel');
    var yearLabel   = picker.querySelector('.eec-cal__picker-year-label');
    var monthsGrid  = picker.querySelector('.eec-cal__picker-months-grid');
    var prevYearBtn = picker.querySelector('.eec-cal__picker-prev-year');
    var nextYearBtn = picker.querySelector('.eec-cal__picker-next-year');

    var currentYear  = parseInt(picker.dataset.year,  10);
    var currentMonth = parseInt(picker.dataset.month, 10);
    var displayYear  = currentYear;

    // Build a lookup of months that have events for dot rendering.
    var eventMonths = {};
    try {
      JSON.parse(picker.dataset.eventMonths || '[]').forEach(function (k) {
        eventMonths[k] = true;
      });
    } catch (e) {}

    function renderMonths() {
      yearLabel.textContent = displayYear;
      monthsGrid.innerHTML  = '';

      for (var m = 1; m <= 12; m++) {
        var btn = document.createElement('button');
        btn.type        = 'button';
        btn.textContent = MONTHS[m - 1];
        btn.className   = 'eec-cal__picker-month';

        if (displayYear === currentYear && m === currentMonth) {
          btn.classList.add('eec-cal__picker-month--active');
        }

        if (eventMonths[displayYear + '-' + m]) {
          var dot = document.createElement('span');
          dot.className = 'eec-cal__picker-month-dot';
          btn.appendChild(dot);
        }

        (function (y, mo) {
          btn.addEventListener('click', function (e) {
            e.stopPropagation();
            closePanel();
            switchMonth(cal, y, mo);
          });
        }(displayYear, m));

        monthsGrid.appendChild(btn);
      }
    }

    function openPanel() {
      displayYear = currentYear;
      renderMonths();
      panel.hidden = false;
      panel.setAttribute('aria-hidden', 'false');
      toggle.setAttribute('aria-expanded', 'true');
    }

    function closePanel() {
      panel.hidden = true;
      panel.setAttribute('aria-hidden', 'true');
      toggle.setAttribute('aria-expanded', 'false');
    }

    toggle.addEventListener('click', function (e) {
      e.stopPropagation();
      panel.hidden ? openPanel() : closePanel();
    });

    prevYearBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      displayYear--;
      renderMonths();
    });

    nextYearBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      displayYear++;
      renderMonths();
    });

    // Stop panel clicks reaching the global close handler.
    panel.addEventListener('click', function (e) { e.stopPropagation(); });
  }

  function initInteractions(cal) {
    var isTouch = ('ontouchstart' in window) || (navigator.maxTouchPoints > 0);

    function hideAllPopups() {
      cal.querySelectorAll('.eec-cal__popup--visible').forEach(function (p) {
        p.classList.remove('eec-cal__popup--visible');
        p.setAttribute('aria-hidden', 'true');
      });
    }

    // Mobile: tap a day cell to scroll to the matching event card in the list below.
    if (isTouch) {
      cal.querySelectorAll('.eec-cal__cell--has-events').forEach(function (cell) {
        var firstLink = cell.querySelector('.eec-cal__event-link');
        if (!firstLink) { return; }

        cell.addEventListener('click', function (e) {
          if (e.target.tagName !== 'A') {
            var anchor = document.getElementById('eec-event-' + firstLink.dataset.postId);
            if (anchor) {
              anchor.scrollIntoView({ behavior: 'smooth', block: 'start' });
            } else {
              window.location.href = firstLink.href;
            }
          }
        });
      });
      return;
    }

    // Desktop: hovering an event link shows its popup.
    cal.querySelectorAll('.eec-cal__event-link').forEach(function (link) {
      var popup = link.parentElement.querySelector('.eec-cal__popup');
      if (!popup) { return; }

      var hideTimer = null;

      function showPopup() {
        clearTimeout(hideTimer);
        hideAllPopups();
        popup.classList.add('eec-cal__popup--visible');
        popup.setAttribute('aria-hidden', 'false');
        positionPopup(link, popup);
      }

      function hidePopup() {
        popup.classList.remove('eec-cal__popup--visible');
        popup.setAttribute('aria-hidden', 'true');
      }

      link.addEventListener('mouseenter', showPopup);
      link.addEventListener('mouseleave', function () {
        // Short delay lets the user move the cursor onto the popup.
        hideTimer = setTimeout(hidePopup, 180);
      });
      popup.addEventListener('mouseenter', function () { clearTimeout(hideTimer); });
      popup.addEventListener('mouseleave', hidePopup);
    });
  }

  function positionPopup(link, popup) {
    var rect        = link.getBoundingClientRect();
    var vpWidth     = window.innerWidth;
    var vpHeight    = window.innerHeight;
    // Read width from computed style so it respects the Elementor slider control.
    var popupWidth  = parseInt(window.getComputedStyle(popup).width, 10) || 260;
    var popupHeight = popup.offsetHeight || 320;
    var gap         = 12;

    var left = rect.right + gap;
    var top  = rect.top;

    // Flip left if popup would overflow right edge.
    if (left + popupWidth > vpWidth - gap) { left = rect.left - popupWidth - gap; }
    // Clamp vertically within viewport.
    if (top + popupHeight > vpHeight - gap) { top = vpHeight - popupHeight - gap; }
    if (top < gap) { top = gap; }

    popup.style.left = left + 'px';
    popup.style.top  = top  + 'px';
  }

  // ---- Boot ----
  document.querySelectorAll('.eec-cal').forEach(initCalendar);

}());
