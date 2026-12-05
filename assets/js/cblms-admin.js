(function () {
	'use strict';

	function postAdmin(action, data) {
		if (typeof cblmsAdminData === 'undefined') {
			return Promise.reject(new Error('Missing cblmsAdminData'));
		}
		var fd = new FormData();
		Object.keys(data || {}).forEach(function (k) {
			fd.append(k, data[k]);
		});
		fd.append('action', action);
		fd.append('nonce', cblmsAdminData.nonce);

		return fetch(cblmsAdminData.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: fd
		}).then(function (r) {
			return r.json();
		});
	}

	// Add Topic in Course Editor.
	var addTopicBtn = document.getElementById('cblms-add-topic-btn');
	if (addTopicBtn) {
		addTopicBtn.addEventListener('click', function () {
			var input = document.getElementById('cblms-new-topic-title');
			var title = input ? input.value.trim() : '';
			if (!title) return;
			postAdmin('cblms_admin_add_topic', {
				course_id: addTopicBtn.getAttribute('data-course-id'),
				title: title
			}).then(function (res) {
				if (res && res.success) window.location.reload();
			});
		});
	}

	// Add Lesson/Quiz inside Topic.
	document.addEventListener('click', function (e) {
		var btn = e.target.closest('.cblms-add-item-btn');
		if (!btn) return;
		var wrap = btn.closest('.cblms-builder-topic');
		var input = wrap ? wrap.querySelector('.cblms-new-item-title') : null;
		var title = input ? input.value.trim() : '';
		if (!title) return;
		postAdmin('cblms_admin_add_item', {
			topic_id: btn.getAttribute('data-topic-id'),
			type: btn.getAttribute('data-type'),
			title: title
		}).then(function (res) {
			if (res && res.success) window.location.reload();
		});
	});

	// Add / Delete Question in Quiz Editor.
	var addQBtn = document.getElementById('cblms-add-question-btn');
	if (addQBtn) {
		addQBtn.addEventListener('click', function () {
			postAdmin('cblms_admin_add_question', {
				quiz_id: addQBtn.getAttribute('data-quiz-id'),
				title: (document.getElementById('cblms-q-title') || {}).value || '',
				question_type: (document.getElementById('cblms-q-type') || {}).value || 'single_choice',
				mark: (document.getElementById('cblms-q-mark') || {}).value || '1',
				answers: (document.getElementById('cblms-q-answers') || {}).value || ''
			}).then(function (res) {
				if (res && res.success) window.location.reload();
			});
		});
	}

	document.addEventListener('click', function (e) {
		var delBtn = e.target.closest('.cblms-del-question-btn');
		if (!delBtn) return;
		if (!window.confirm('Delete this question?')) return;
		postAdmin('cblms_admin_delete_question', {
			question_id: delBtn.getAttribute('data-question-id')
		}).then(function (res) {
			if (res && res.success) window.location.reload();
		});
	});

	// Admin Quiz Attempt Review (Mark Correct / Incorrect).
	document.addEventListener('click', function (e) {
		var revBtn = e.target.closest('.cblms-rev-btn');
		if (!revBtn) return;
		var row = revBtn.closest('tr');
		var attemptId = revBtn.getAttribute('data-attempt-id');
		var answerRowId = revBtn.getAttribute('data-answer-row-id');
		var mark = revBtn.getAttribute('data-mark');

		revBtn.disabled = true;
		postAdmin('cblms_review_attempt_answer', {
			attempt_id: attemptId,
			answer_row_id: answerRowId,
			mark_correct: mark
		}).then(function (res) {
			revBtn.disabled = false;
			if (!res || !res.success || !res.data.summary) return;
			var s = res.data.summary;
			var ok = !!res.data.is_correct;

			if (row) {
				var passBtn = row.querySelector('.cblms-rev-pass');
				var failBtn = row.querySelector('.cblms-rev-fail');
				if (passBtn) passBtn.classList.toggle('is-active', ok);
				if (failBtn) failBtn.classList.toggle('is-active', !ok);

				var pill = row.querySelector('.cblms-row-result-cell .cblms-pill');
				if (pill) {
					pill.className = 'cblms-pill ' + (ok ? 'is-pass' : 'is-fail');
					pill.textContent = ok ? 'Correct' : 'Incorrect';
				}
				if (Array.isArray(res.data.items)) {
					res.data.items.forEach(function (it) {
						if (String(it.answer_row_id) === String(answerRowId)) {
							var sc = row.querySelector('.cblms-row-score');
							if (sc) sc.textContent = 'Score: ' + it.achieved_mark + '/' + it.question_mark;
						}
					});
				}
			}

			var elC = document.getElementById('cblms-sum-correct');
			var elI = document.getElementById('cblms-sum-incorrect');
			var elE = document.getElementById('cblms-sum-earned');
			var elR = document.getElementById('cblms-sum-result');
			if (elC) elC.textContent = String(s.correct_count);
			if (elI) elI.textContent = String(s.incorrect_count);
			if (elE) elE.textContent = s.earned_marks + ' (' + s.percentage + '%)';
			if (elR) {
				elR.className = 'cblms-pill ' + (s.result === 'pass' ? 'is-pass' : 'is-fail');
				elR.textContent = s.result === 'pass' ? 'Pass' : 'Fail';
			}
		});
	});

	// Admin Quiz Attempt Instructor Feedback Save.
	var feedbackForm = document.getElementById('cblms-admin-feedback-form');
	if (feedbackForm) {
		feedbackForm.addEventListener('submit', function (e) {
			e.preventDefault();
			var btn = document.getElementById('cblms-admin-feedback-btn');
			var status = document.getElementById('cblms-admin-feedback-status');
			var input = document.getElementById('cblms-admin-feedback-input');
			if (btn) btn.disabled = true;
			if (status) status.textContent = 'Saving...';

			postAdmin('cblms_save_attempt_feedback', {
				attempt_id: feedbackForm.getAttribute('data-attempt-id'),
				feedback: input ? input.value : ''
			}).then(function (res) {
				if (btn) btn.disabled = false;
				if (status) {
					status.textContent = (res && res.success) ? 'Feedback saved!' : 'Could not save feedback.';
				}
			}).catch(function () {
				if (btn) btn.disabled = false;
				if (status) status.textContent = 'Network error.';
			});
		});
	}

	// Manual Enrollment Modal Drawer.
	var enrollDrawer = document.getElementById('cblms-enroll-drawer');
	var openEnrollBtn = document.getElementById('cblms-open-enroll-drawer');
	var closeEnrollBtn = document.getElementById('cblms-close-enroll-drawer');
	var cancelEnrollBtn = document.getElementById('cblms-cancel-enroll-drawer');
	function toggleEnrollDrawer(show) {
		if (!enrollDrawer) return;
		enrollDrawer.hidden = !show;
	}
	if (openEnrollBtn) {
		openEnrollBtn.addEventListener('click', function () { toggleEnrollDrawer(true); });
	}
	if (closeEnrollBtn) {
		closeEnrollBtn.addEventListener('click', function () { toggleEnrollDrawer(false); });
	}
	if (cancelEnrollBtn) {
		cancelEnrollBtn.addEventListener('click', function () { toggleEnrollDrawer(false); });
	}
	if (enrollDrawer) {
		enrollDrawer.addEventListener('click', function (e) {
			if (e.target === enrollDrawer) toggleEnrollDrawer(false);
		});
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && !enrollDrawer.hidden) toggleEnrollDrawer(false);
		});
	}

	// Enrollments Select All & Bulk Action Form.
	var selectAll = document.getElementById('cblms-enroll-select-all');
	if (selectAll) {
		selectAll.addEventListener('change', function () {
			document.querySelectorAll('.cblms-enroll-check').forEach(function (cb) {
				cb.checked = selectAll.checked;
			});
		});
	}

	var bulkForm = document.getElementById('cblms-bulk-enroll-form');
	if (bulkForm) {
		bulkForm.addEventListener('submit', function (e) {
			var opEl = document.getElementById('cblms-bulk-op');
			var op = opEl ? opEl.value : '';
			var checked = Array.prototype.slice.call(document.querySelectorAll('.cblms-enroll-check:checked'));
			if (!op || !checked.length) {
				e.preventDefault();
				alert('Please select a bulk action and at least one enrollment.');
				return;
			}
			if (op === 'delete' && !window.confirm('Delete selected enrollments permanently?')) {
				e.preventDefault();
				return;
			}
			var box = document.getElementById('cblms-bulk-ids');
			if (box) {
				box.innerHTML = '';
				checked.forEach(function (cb) {
					var inp = document.createElement('input');
					inp.type = 'hidden';
					inp.name = 'enroll_ids[]';
					inp.value = cb.value;
					box.appendChild(inp);
				});
			}
		});
	}

	document.addEventListener('click', function (e) {
		var del = e.target.closest('.cblms-confirm-delete');
		if (del && !window.confirm('Delete this enrollment permanently?')) {
			e.preventDefault();
		}
	});
})();
