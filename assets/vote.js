(function () {
  'use strict';

  function $(selector, context) {
    return (context || document).querySelector(selector);
  }

  function $$(selector, context) {
    return Array.prototype.slice.call((context || document).querySelectorAll(selector));
  }

  function on(element, event, handler, options) {
    element.addEventListener(event, handler, options || false);
  }

  function showToast(message, type) {
    if (!message) {
      return;
    }
    var container = $('.votemini-toast-container');
    if (!container) {
      container = document.createElement('div');
      container.className = 'votemini-toast-container';
      document.body.appendChild(container);
    }
    var toast = document.createElement('div');
    toast.className = 'votemini-toast is-' + (type || 'info');
    toast.textContent = message;
    container.appendChild(toast);
    window.requestAnimationFrame(function () {
      toast.classList.add('is-visible');
    });
    window.setTimeout(function () {
      toast.classList.remove('is-visible');
      window.setTimeout(function () {
        if (toast.parentNode) {
          toast.parentNode.removeChild(toast);
        }
      }, 220);
    }, 2600);
  }

  function clearPageCache() {
    var swups = [window.swup, window.xproSwup];
    swups.forEach(function (instance) {
      if (instance && instance.cache && typeof instance.cache.clear === 'function') {
        instance.cache.clear();
      }
    });
  }

  function formatCount(n) {
    n = Number(n) || 0;
    if (n >= 10000) {
      return (n / 10000).toFixed(1).replace(/\.0$/, '') + '万';
    }
    return String(n);
  }

  function pad(n) {
    return String(n).padStart(2, '0');
  }

  function formatDate(d) {
    return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate())
      + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
  }

  function renderDeadline(el, date, expired) {
    if (!el) {
      return;
    }
    if (expired) {
      el.textContent = '投票已结束';
    } else if (date && !isNaN(date.getTime())) {
      el.textContent = '截止日期 ' + formatDate(date);
    }
  }

  function createOptionsDesc(card, container, max) {
    if ($('.vote-card-options-desc', container)) {
      return;
    }
    var desc = document.createElement('div');
    desc.className = 'vote-card-options-desc';
    desc.innerHTML = '<span class="vote-card-options-label">投票选项</span><span class="vote-card-options-limit"></span>';
    container.insertBefore(desc, container.firstChild);
    var limitEl = $('.vote-card-options-limit', desc);
    if (limitEl) {
      limitEl.textContent = max > 0 ? '最多选' + max + '项' : '可多选';
    }
  }

  function createExpandBtn(card, container) {
    var wrapper = $('.vote-card-expand', card);
    if (!wrapper) {
      wrapper = document.createElement('div');
      wrapper.className = 'vote-card-expand';
      wrapper.innerHTML = '<button class="vote-card-expand-btn" type="button" aria-expanded="false">'
        + '<span class="vote-card-expand-text">展开全部选项</span>'
        + '<svg class="vote-card-expand-arrow" aria-hidden="true" viewBox="0 0 24 24">'
        + '<path d="M11.9999 13.1714L16.9497 8.22168L18.3639 9.63589L11.9999 15.9999L5.63599 9.63589L7.0502 8.22168L11.9999 13.1714Z"></path>'
        + '</svg></button>';
      container.parentNode.insertBefore(wrapper, container.nextSibling);
    }
    var btn = $('.vote-card-expand-btn', wrapper);
    var text = $('.vote-card-expand-text', wrapper);
    if (!btn || !text) {
      return;
    }
    var isCollapsed = container.classList.contains('collapsed');
    btn.setAttribute('aria-expanded', isCollapsed ? 'false' : 'true');
    text.textContent = isCollapsed ? '展开全部选项' : '收起';
    if (btn.dataset.voteExpandBound === 'true') {
      return;
    }
    btn.dataset.voteExpandBound = 'true';
    on(btn, 'click', function () {
      var collapsed = container.classList.contains('collapsed');
      if (collapsed) {
        container.classList.remove('collapsed');
        btn.setAttribute('aria-expanded', 'true');
        text.textContent = '收起';
      } else {
        container.classList.add('collapsed');
        btn.setAttribute('aria-expanded', 'false');
        text.textContent = '展开全部选项';
      }
    });
  }

  function createSubmitBtn(footer) {
    var btn = $('.vote-card-submit', footer);
    if (!btn) {
      btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'vote-card-submit';
      footer.appendChild(btn);
    }
    if (!btn.textContent) {
      btn.textContent = '投票';
    }
    return btn;
  }

  function handleOptionClick(card, opt, max, options, submitBtn) {
    var isSelected = opt.classList.contains('is-selected');
    var indicator = $('.vote-card-indicator', opt);
    if (isSelected) {
      opt.classList.remove('is-selected');
      if (indicator) {
        indicator.setAttribute('aria-checked', 'false');
      }
    } else {
      var selectedCount = options.filter(function (o) {
        return o.classList.contains('is-selected');
      }).length;
      if (max > 0 && selectedCount >= max) {
        if (max === 1) {
          options.forEach(function (o) {
            o.classList.remove('is-selected');
            var otherInd = $('.vote-card-indicator', o);
            if (otherInd) {
              otherInd.setAttribute('aria-checked', 'false');
            }
          });
        } else {
          showToast('最多选择 ' + max + ' 项', 'warning');
          return;
        }
      }
      opt.classList.add('is-selected');
      if (indicator) {
        indicator.setAttribute('aria-checked', 'true');
      }
    }
    if (submitBtn) {
      var hasSelection = options.some(function (o) {
        return o.classList.contains('is-selected');
      });
      submitBtn.classList.toggle('visible', hasSelection);
    }
  }

  function lockResults(card, options, selectedKeys) {
    options.forEach(function (opt) {
      opt.classList.remove('is-selected');
      var indicator = $('.vote-card-indicator', opt);
      if (indicator) {
        indicator.setAttribute('aria-checked', 'false');
      }
      opt.classList.toggle('is-user-choice', selectedKeys.indexOf(opt.dataset.option) !== -1);
    });
  }

  function renderResults(card, data, options, totalEl) {
    if (totalEl) {
      totalEl.textContent = formatCount(data.total);
    }
    var unitEl = $('.vote-card-join-unit', card);
    if (unitEl) {
      unitEl.textContent = '人参与';
    }
    var results = data.results || {};
    var total = Number(data.total) || 0;
    var maxCount = 0;
    var counts = options.map(function (opt) {
      var count = Number(results[opt.dataset.option]) || 0;
      if (count > maxCount) {
        maxCount = count;
      }
      return { opt: opt, count: count };
    });
    counts.forEach(function (item) {
      var percent = total > 0 ? (item.count / total * 100).toFixed(1) : '0.0';
      var progressBg = $('.vote-card-progress', item.opt);
      var percentage = $('.vote-card-percent', item.opt);
      if (progressBg) {
        progressBg.style.width = percent + '%';
      }
      if (percentage) {
        percentage.textContent = percent + '%';
      }
      var isHighest = item.count > 0 && item.count === maxCount;
      item.opt.classList.toggle('highest-vote', isHighest);
    });
  }

  function submitVote(card, voteId, options, totalEl, submitBtn) {
    if (card.classList.contains('is-voted') || card.classList.contains('is-expired') || card.classList.contains('is-locked')) {
      showToast('投票失败', 'danger');
      return;
    }

    var selectedKeys = options
      .filter(function (o) {
        return o.classList.contains('is-selected');
      })
      .map(function (o) {
        return o.dataset.option;
      })
      .filter(Boolean);

    if (selectedKeys.length === 0) {
      return;
    }

    var api = card.dataset.api;
    if (!api) {
      return;
    }

    var form = new URLSearchParams();
    form.append('do', 'vote');
    form.append('vote_id', voteId);
    form.append('_', card.dataset.token || '');
    selectedKeys.forEach(function (key) {
      form.append('selected[]', key);
    });

    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.textContent = '提交中...';
    }

    fetch(api, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: form.toString()
    })
      .then(function (response) {
        return response.json();
      })
      .then(function (res) {
        if (res && res.code === 0) {
          var data = res.data || {};
          var state = {
            total: Number(data.total) || 0,
            results: data.results || {},
            selected: (data.selected || selectedKeys).map(String),
            voted: true,
            expired: !!data.expired
          };

          card.classList.add('is-voted');
          if (state.expired) {
            card.classList.add('is-expired', 'ended');
          }
          card.dataset.state = JSON.stringify(state);
          lockResults(card, options, state.selected);
          renderResults(card, state, options, totalEl);

          if (submitBtn) {
            submitBtn.classList.remove('visible');
            submitBtn.disabled = false;
            submitBtn.textContent = '投票';
          }
          var votedText = $('.vote-card-voted-text', card);
          if (votedText) {
            votedText.textContent = '已投票';
          }
          showToast(res.msg || '投票成功', 'success');
          clearPageCache();
          document.dispatchEvent(new CustomEvent('votemini:voted', {
            detail: { voteId: voteId, data: state }
          }));
        } else {
          if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.textContent = '投票';
          }
          showToast((res && res.msg) || '投票失败', 'danger');
          if (res && res.expired) {
            window.setTimeout(function () {
              window.location.reload();
            }, 600);
          }
        }
      })
      .catch(function () {
        if (submitBtn) {
          submitBtn.disabled = false;
          submitBtn.textContent = '投票';
        }
        showToast('网络错误，请稍后重试', 'danger');
      });
  }

  function setupCard(card) {
    if (card.dataset.voteminiBound === 'true') {
      return;
    }

    var api = card.dataset.api;
    var voteId = card.dataset.vote;
    if (!api || !voteId) {
      return;
    }

    var type = card.dataset.type || 'single';
    var max = parseInt(card.dataset.max, 10) || (type === 'single' ? 1 : 0);
    var options = $$('.vote-card-option[data-option]', card);
    var totalEl = $('.vote-card-join-count', card);
    var deadlineEl = $('.vote-card-deadline', card);
    var footer = $('.vote-card-footer', card);
    var optionsContainer = $('.vote-card-options', card);
    if (options.length === 0) {
      return;
    }
    card.dataset.voteminiBound = 'true';

    var state = { total: 0, results: {}, selected: [], voted: false, expired: false, locked: false };
    if (card.dataset.state) {
      try {
        var parsed = JSON.parse(card.dataset.state);
        if (parsed && typeof parsed === 'object') {
          state = Object.assign(state, parsed);
        }
      } catch (err) {
        // 忽略无效的初始数据
      }
    }

    var deadline = card.dataset.deadline;
    var deadlineDate = deadline ? new Date(deadline) : null;
    var isExpired = (deadlineDate && !isNaN(deadlineDate.getTime()) && Date.now() > deadlineDate.getTime())
      || !!state.expired
      || card.classList.contains('is-expired');
    var isLocked = !!state.locked || card.classList.contains('is-locked');

    renderDeadline(deadlineEl, deadlineDate, isExpired);

    if (optionsContainer && !$('.vote-card-options-desc', optionsContainer)) {
      createOptionsDesc(card, optionsContainer, max);
    }

    if (options.length > 9) {
      if (optionsContainer) {
        optionsContainer.classList.add('collapsed');
        createExpandBtn(card, optionsContainer);
      }
    }

    if (state.voted) {
      card.classList.add('is-voted');
      var votedText = $('.vote-card-voted-text', card);
      if (votedText) {
        votedText.textContent = '已投票';
      }
    }
    if (isExpired) {
      card.classList.add('is-expired', 'ended');
    }
    if (isLocked) {
      card.classList.add('is-locked');
    }

    var selectedKeys = (state.selected || []).map(String);

    if (state.voted || isExpired || isLocked) {
      if (state.voted || isExpired) {
        lockResults(card, options, selectedKeys);
        renderResults(card, state, options, totalEl);
      }
      return;
    }

    renderResults(card, state, options, totalEl);

    var submitBtn = footer ? createSubmitBtn(footer) : null;

    options.forEach(function (opt) {
      on(opt, 'click', function () {
        if (card.classList.contains('is-voted') || card.classList.contains('is-expired') || card.classList.contains('is-locked')) {
          return;
        }
        if (deadlineDate && !isNaN(deadlineDate.getTime()) && Date.now() > deadlineDate.getTime()) {
          card.classList.add('is-expired', 'ended');
          renderDeadline(deadlineEl, deadlineDate, true);
          showToast('投票已结束', 'warning');
          return;
        }
        handleOptionClick(card, opt, max, options, submitBtn);
      });

      var indicator = $('.vote-card-indicator', opt);
      if (indicator) {
        on(indicator, 'keydown', function (e) {
          if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            indicator.click();
          }
        });
      }
    });

    if (submitBtn) {
      on(submitBtn, 'click', function () {
        submitVote(card, voteId, options, totalEl, submitBtn);
      });
    }
  }

  function initAll() {
    $$('.vote-card[data-vote]').forEach(setupCard);
  }

  window.VoteminiVote = { init: initAll };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAll);
  } else {
    initAll();
  }

  if (window.MutationObserver) {
    var scheduled = false;
    var observer = new MutationObserver(function () {
      if (scheduled) {
        return;
      }
      scheduled = true;
      window.requestAnimationFrame(function () {
        scheduled = false;
        initAll();
      });
    });
    observer.observe(document.documentElement, { childList: true, subtree: true });
  }
})();
