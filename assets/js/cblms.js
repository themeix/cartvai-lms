(function () {
	'use strict';

	function postAjax(action, payload) {
		if (typeof cblmsData === 'undefined') {
			return Promise.reject(new Error('Missing cblmsData'));
		}
		var fd = payload instanceof FormData ? payload : new FormData();
		if (!(payload instanceof FormData)) {
			Object.keys(payload || {}).forEach(function (k) {
				fd.append(k, payload[k]);
			});
		}
		fd.append('action', action);
		fd.append('nonce', cblmsData.nonce);

		return fetch(cblmsData.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: fd
		}).then(function (r) {
			return r.json();
		});
	}

	// 1. Disable context menu on video player container cleanly (no inline oncontextmenu).
	document.addEventListener('contextmenu', function (e) {
		if (e.target && e.target.closest('.cblms-player-wrap')) {
			e.preventDefault();
		}
	});

	// 2. Click-to-load YouTube Player.
	document.addEventListener('click', function (e) {
		var facade = e.target.closest('.cblms-yt-facade');
		if (!facade) return;
		var wrap = facade.closest('[data-cblms-player="youtube"]');
		if (!wrap) return;
		var ytId = wrap.getAttribute('data-yt-id');
		var mount = wrap.querySelector('.cblms-yt-mount');
		if (!ytId || !mount) return;

		var iframe = document.createElement('iframe');
		iframe.setAttribute('src', 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(ytId) + '?autoplay=1&rel=0&modestbranding=1');
		iframe.setAttribute('allow', 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture');
		iframe.setAttribute('allowfullscreen', 'allowfullscreen');
		mount.innerHTML = '';
		mount.appendChild(iframe);
		mount.hidden = false;
		facade.remove();
	});

	// 3. Printable certificate button.
	document.addEventListener('click', function (e) {
		if (e.target.closest('[data-cblms-print]')) {
			window.print();
		}
	});

	// 4. Mobile Curriculum Sidebar Toggle.
	var sidebar = document.getElementById('cblms-sidebar');
	var openBtn = document.getElementById('cblms-sidebar-open');
	var closeBtn = document.getElementById('cblms-sidebar-close');
	if (sidebar && openBtn) {
		openBtn.addEventListener('click', function () {
			sidebar.classList.add('is-open');
		});
	}
	if (sidebar && closeBtn) {
		closeBtn.addEventListener('click', function () {
			sidebar.classList.remove('is-open');
		});
	}

	// 5. Quiz AJAX Submission.
	var quizForm = document.getElementById('cblms-quiz-form');
	if (quizForm) {
		quizForm.addEventListener('submit', function (e) {
			e.preventDefault();
			var submitBtn = document.getElementById('cblms-quiz-submit');
			var resultBox = document.getElementById('cblms-quiz-result');
			var quizId = quizForm.getAttribute('data-quiz-id');

			if (submitBtn) {
				submitBtn.disabled = true;
				submitBtn.textContent = 'জমা দেওয়া হচ্ছে...';
			}

			var fd = new FormData(quizForm);
			fd.append('quiz_id', quizId);

			postAjax('cblms_submit_quiz', fd)
				.then(function (res) {
					if (submitBtn) {
						submitBtn.disabled = false;
						submitBtn.textContent = 'আবার জমা দিন';
					}
					if (!res || !res.success) {
						alert((res && res.data && res.data.message) ? res.data.message : 'কুইজ জমা দেওয়া যায়নি।');
						return;
					}
					var d = res.data;
					if (resultBox) {
						resultBox.hidden = false;
						resultBox.className = 'cblms-quiz-result ' + (d.passed ? 'is-pass' : 'is-fail');
						resultBox.textContent = (d.passed ? 'অভিনন্দন! আপনি পাস করেছেন — ' : 'দুঃখিত, পাস করেননি — ') +
							'প্রাপ্ত নম্বর: ' + d.earned_marks + ' / ' + d.total_marks + ' (' + d.percentage + '%)';
						resultBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
					}
					if (Array.isArray(d.details)) {
						d.details.forEach(function (q) {
							var card = quizForm.querySelector('[data-question-id="' + q.question_id + '"]');
							if (!card) return;
							card.querySelectorAll('.cblms-q-option').forEach(function (opt) {
								opt.classList.remove('is-correct', 'is-wrong');
								var aid = parseInt(opt.getAttribute('data-answer-id'), 10);
								if (q.correct_ids.indexOf(aid) !== -1) {
									opt.classList.add('is-correct');
								} else if (q.chosen_ids.indexOf(aid) !== -1) {
									opt.classList.add('is-wrong');
								}
							});
						});
					}
				})
				.catch(function () {
					if (submitBtn) {
						submitBtn.disabled = false;
						submitBtn.textContent = 'উত্তর জমা দিন';
					}
					alert('নেটওয়ার্ক ত্রুটি হয়েছে, আবার চেষ্টা করুন।');
				});
		});
	}

	// 6. Attempt Detail Modal (Frontend My Account).
	var modal = document.getElementById('cblms-attempt-modal');
	var modalBody = document.getElementById('cblms-modal-body');
	var modalClose = document.getElementById('cblms-modal-close');
	function closeFrontendModal() {
		if (!modal) return;
		modal.hidden = true;
		modal.style.display = 'none';
	}
	if (modal && modalClose) {
		modalClose.addEventListener('click', closeFrontendModal);
		modal.addEventListener('click', function (e) {
			if (e.target === modal) closeFrontendModal();
		});
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && !modal.hidden) closeFrontendModal();
		});
	}

	function renderAttemptModalContent(data) {
		if (!modalBody) return;
		modalBody.innerHTML = '';

		var s = data.summary || {};
		var items = Array.isArray(data.items) ? data.items : [];

		// Course + Quiz heading
		if (s.course_title) {
			var cp = document.createElement('p');
			cp.className = 'cblms-detail-course';
			cp.textContent = 'কোর্স: ' + s.course_title;
			modalBody.appendChild(cp);
		}
		if (s.quiz_title) {
			var qt = document.createElement('h4');
			qt.className = 'cblms-detail-modal-title';
			qt.textContent = 'কুইজ: ' + s.quiz_title;
			modalBody.appendChild(qt);
		}

		// Summary grid
		var sumGrid = document.createElement('div');
		sumGrid.className = 'cblms-attempt-summary-card';
		var stats = [
			['শিক্ষার্থী', (s.student_name || '') + (s.student_email ? ' (' + s.student_email + ')' : '')],
			['তারিখ', s.date_formatted || '—'],
			['মোট প্রশ্ন', String(s.total_questions || 0)],
			['কুইজের সময়', s.quiz_time_formatted || '0m 0s'],
			['ব্যয়িত সময়', s.attempt_time_formatted || '0m 0s'],
			['মোট নম্বর', String(s.total_marks || '0.00')],
			['পাস মার্ক', (s.pass_marks || '0.00') + ' (' + (s.passing_grade || 0) + '%)'],
			['সঠিক উত্তর', String(s.correct_count || 0)],
			['ভুল উত্তর', String(s.incorrect_count || 0)],
			['প্রাপ্ত নম্বর', (s.earned_marks || '0.00') + ' (' + (s.percentage || 0) + '%)'],
			['ফলাফল', s.result === 'pass' ? 'পাস (PASS)' : 'ফেল (FAIL)']
		];
		stats.forEach(function (pair) {
			var cell = document.createElement('div');
			cell.className = 'cblms-summary-cell';
			var lbl = document.createElement('span');
			lbl.className = 'cblms-summary-label';
			lbl.textContent = pair[0];
			var val = document.createElement('strong');
			val.className = 'cblms-summary-val';
			val.textContent = pair[1];
			cell.appendChild(lbl);
			cell.appendChild(val);
			sumGrid.appendChild(cell);
		});
		modalBody.appendChild(sumGrid);

		// Questions Overview table
		var wrap = document.createElement('div');
		wrap.className = 'cblms-table-wrap';
		var tbl = document.createElement('table');
		tbl.className = 'cblms-table cblms-overview-table';

		var thead = document.createElement('thead');
		var hr = document.createElement('tr');
		var cols = ['নং', 'প্রশ্ন', 'প্রদত্ত উত্তর', 'সঠিক উত্তর', 'ফলাফল'];
		if (s.can_review) cols.push('রিভিউ');
		cols.forEach(function (h) {
			var th = document.createElement('th');
			th.textContent = h;
			hr.appendChild(th);
		});
		thead.appendChild(hr);
		tbl.appendChild(thead);

		var tbody = document.createElement('tbody');
		items.forEach(function (item, idx) {
			var tr = document.createElement('tr');
			var tdNo = document.createElement('td');
			tdNo.textContent = String(idx + 1);
			var tdQ = document.createElement('td');
			tdQ.textContent = item.question_title || '';
			var tdC = document.createElement('td');
			tdC.textContent = item.chosen || '—';
			var tdK = document.createElement('td');
			tdK.textContent = item.correct || '—';
			var tdR = document.createElement('td');
			var pill = document.createElement('span');
			pill.className = 'cblms-pill ' + (item.is_correct ? 'is-pass' : 'is-fail');
			pill.textContent = (item.is_correct ? 'সঠিক' : 'ভুল') + ' (' + item.achieved_mark + '/' + item.question_mark + ')';
			tdR.appendChild(pill);

			tr.appendChild(tdNo);
			tr.appendChild(tdQ);
			tr.appendChild(tdC);
			tr.appendChild(tdK);
			tr.appendChild(tdR);

			if (s.can_review) {
				var tdRev = document.createElement('td');
				var bWrap = document.createElement('div');
				bWrap.className = 'cblms-review-btns';
				[1, 0].forEach(function (m) {
					var rb = document.createElement('button');
					rb.type = 'button';
					rb.className = 'cblms-rev-btn ' + (m === 1 ? 'cblms-rev-pass' : 'cblms-rev-fail') + ((item.is_correct === (m === 1)) ? ' is-active' : '');
					rb.textContent = m === 1 ? '✓' : '✕';
					rb.addEventListener('click', function () {
						rb.disabled = true;
						postAjax('cblms_review_attempt_answer', {
							attempt_id: s.attempt_id,
							answer_row_id: item.answer_row_id,
							mark_correct: m
						}).then(function (r2) {
							rb.disabled = false;
							if (r2 && r2.success && r2.data) {
								renderAttemptModalContent(r2.data);
							}
						});
					});
					bWrap.appendChild(rb);
				});
				tdRev.appendChild(bWrap);
				tr.appendChild(tdRev);
			}
			tbody.appendChild(tr);
		});
		tbl.appendChild(tbody);
		wrap.appendChild(tbl);
		modalBody.appendChild(wrap);

		// Instructor Feedback box (always visible to student if feedback exists, editable for instructor/admin)
		var fbBox = document.createElement('div');
		fbBox.className = 'cblms-feedback-panel';
		var fbH = document.createElement('h4');
		fbH.textContent = 'ইনস্ট্রাক্টর ফিডব্যাক';
		fbBox.appendChild(fbH);

		var fbTextPlain = (s.instructor_feedback || '').replace(/<[^>]*>/g, '').trim();
		if (fbTextPlain) {
			var fbMsg = document.createElement('div');
			fbMsg.className = 'cblms-feedback-student-msg';
			fbMsg.textContent = fbTextPlain;
			fbBox.appendChild(fbMsg);
		} else if (!s.can_review) {
			var fbEmpty = document.createElement('p');
			fbEmpty.className = 'cblms-muted';
			fbEmpty.textContent = 'এখনো কোনো ইনস্ট্রাক্টর ফিডব্যাক যোগ করা হয়নি।';
			fbBox.appendChild(fbEmpty);
		}

		if (s.can_review) {
			var ta = document.createElement('textarea');
			ta.rows = 3;
			ta.className = 'cblms-feedback-textarea';
			ta.placeholder = 'শিক্ষার্থীর জন্য ইনস্ট্রাক্টর ফিডব্যাক লিখুন...';
			ta.value = fbTextPlain;
			var actRow = document.createElement('div');
			actRow.className = 'cblms-feedback-actions';
			var saveBtn = document.createElement('button');
			saveBtn.type = 'button';
			saveBtn.className = 'cblms-btn cblms-btn-primary';
			saveBtn.textContent = 'ফিডব্যাক সংরক্ষণ করুন';
			var stSpan = document.createElement('span');
			stSpan.className = 'cblms-feedback-status';
			saveBtn.addEventListener('click', function () {
				saveBtn.disabled = true;
				stSpan.textContent = 'সংরক্ষণ হচ্ছে...';
				postAjax('cblms_save_attempt_feedback', {
					attempt_id: s.attempt_id,
					feedback: ta.value
				}).then(function (rf) {
					saveBtn.disabled = false;
					stSpan.textContent = (rf && rf.success) ? 'ফিডব্যাক সংরক্ষিত হয়েছে!' : 'সংরক্ষণ করা যায়নি।';
				});
			});
			actRow.appendChild(saveBtn);
			actRow.appendChild(stSpan);
			fbBox.appendChild(ta);
			fbBox.appendChild(actRow);
		}
		modalBody.appendChild(fbBox);
	}

	document.addEventListener('click', function (e) {
		var btn = e.target.closest('.cblms-attempt-detail-btn');
		if (!btn || !modal || !modalBody) return;
		var id = btn.getAttribute('data-attempt-id');
		modalBody.textContent = 'লোড হচ্ছে...';
		modal.hidden = false;
		modal.style.display = 'grid';

		postAjax('cblms_get_attempt_details', { attempt_id: id }).then(function (res) {
			if (!res || !res.success || !res.data || !res.data.items) {
				modalBody.textContent = 'তথ্য পাওয়া যায়নি।';
				return;
			}
			renderAttemptModalContent(res.data);
		});
	});

	// 7. Issue Certificate from My Courses tab.
	document.addEventListener('click', function (e) {
		var btn = e.target.closest('.cblms-issue-cert-btn');
		if (!btn) return;
		var cid = btn.getAttribute('data-course-id');
		btn.disabled = true;
		postAjax('cblms_issue_certificate', { course_id: cid }).then(function (res) {
			btn.disabled = false;
			if (res && res.success && res.data.view_url) {
				window.open(res.data.view_url, '_blank');
			} else {
				alert((res && res.data && res.data.message) ? res.data.message : 'সার্টিফিকেট ইস্যু করা যায়নি।');
			}
		});
	});

	// 8. Q&A Ask & Reply Forms.
	var qaForm = document.getElementById('cblms-qa-form');
	if (qaForm) {
		qaForm.addEventListener('submit', function (e) {
			e.preventDefault();
			postAjax('cblms_submit_qa', new FormData(qaForm)).then(function (res) {
				if (res && res.success) {
					window.location.reload();
				} else {
					alert((res && res.data && res.data.message) ? res.data.message : 'জমা দেওয়া যায়নি।');
				}
			});
		});
	}

	document.addEventListener('submit', function (e) {
		var replyForm = e.target.closest('.cblms-qa-reply-form');
		if (replyForm) {
			e.preventDefault();
			var fd = new FormData(replyForm);
			fd.append('parent_id', replyForm.getAttribute('data-parent-id'));
			postAjax('cblms_submit_qa', fd).then(function (res) {
				if (res && res.success) {
					window.location.reload();
				}
			});
		}
	});

	// 9. Course Review Form (Course Page & Student Dashboard).
	function bindReviewSubmit(form) {
		if (!form) return;
		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var fd = new FormData(form);
			if (!fd.get('course_id') && form.getAttribute('data-course-id')) {
				fd.append('course_id', form.getAttribute('data-course-id'));
			}
			postAjax('cblms_submit_review', fd).then(function (res) {
				if (res && res.success) {
					window.location.reload();
				} else {
					alert((res && res.data && res.data.message) ? res.data.message : 'জমা দেওয়া যায়নি।');
				}
			});
		});
	}
	bindReviewSubmit(document.getElementById('cblms-review-form'));
	bindReviewSubmit(document.getElementById('cblms-dashboard-review-form'));

	document.addEventListener('click', function (e) {
		var toggleBtn = e.target.closest('.cblms-toggle-edit-review');
		if (toggleBtn) {
			var cid = toggleBtn.getAttribute('data-comment-id');
			var card = toggleBtn.closest('.cblms-review-manage-card');
			var editForm = card ? card.querySelector('.cblms-inline-edit-review[data-comment-id="' + cid + '"]') : null;
			if (editForm) editForm.hidden = !editForm.hidden;
			return;
		}
		var modBtn = e.target.closest('.cblms-rev-mod-btn');
		if (modBtn) {
			var op = modBtn.getAttribute('data-op');
			if (op === 'delete' && !window.confirm('আপনি কি নিশ্চিতভাবে এই রিভিউটি মুছে ফেলতে চান?')) {
				return;
			}
			modBtn.disabled = true;
			postAjax('cblms_manage_review', {
				comment_id: modBtn.getAttribute('data-comment-id'),
				op: op
			}).then(function (res) {
				modBtn.disabled = false;
				if (res && res.success) {
					window.location.reload();
				} else {
					alert((res && res.data && res.data.message) ? res.data.message : 'অপারেশন সম্পন্ন হয়নি।');
				}
			});
		}
	});

	document.addEventListener('submit', function (e) {
		var editForm = e.target.closest('.cblms-inline-edit-review');
		if (!editForm) return;
		e.preventDefault();
		var fd = new FormData(editForm);
		fd.append('comment_id', editForm.getAttribute('data-comment-id'));
		postAjax('cblms_edit_review', fd).then(function (res) {
			if (res && res.success) {
				window.location.reload();
			} else {
				alert((res && res.data && res.data.message) ? res.data.message : 'আপডেট করা যায়নি।');
			}
		});
	});

	// 10. Instructor / Admin Frontend Profile & Quick Course.
	var profForm = document.getElementById('cblms-profile-form');
	if (profForm) {
		profForm.addEventListener('submit', function (e) {
			e.preventDefault();
			postAjax('cblms_save_frontend_profile', new FormData(profForm)).then(function (res) {
				alert((res && res.data && res.data.message) ? res.data.message : 'সেভ হয়েছে।');
			});
		});
	}

	var quickCourseForm = document.getElementById('cblms-quick-course-form');
	if (quickCourseForm) {
		quickCourseForm.addEventListener('submit', function (e) {
			e.preventDefault();
			postAjax('cblms_create_frontend_course', new FormData(quickCourseForm)).then(function (res) {
				if (res && res.success) {
					window.location.reload();
				} else {
					alert((res && res.data && res.data.message) ? res.data.message : 'তৈরি করা যায়নি।');
				}
			});
		});
	}
})();
