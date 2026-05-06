(function () {
	'use strict';

	function formatTime(totalSeconds) {
		var minutes = String(Math.floor(totalSeconds / 60)).padStart(2, '0');
		var seconds = String(totalSeconds % 60).padStart(2, '0');

		return minutes + ':' + seconds;
	}

	function updateProgressStats(root, progress) {
		var currentStreak = root.querySelector('[data-current-streak]');
		var bestStreak = root.querySelector('[data-best-streak]');
		var totalSessions = root.querySelector('[data-total-sessions]');

		if (currentStreak) {
			currentStreak.textContent = progress.current_streak;
		}

		if (bestStreak) {
			bestStreak.textContent = progress.best_streak;
		}

		if (totalSessions) {
			totalSessions.textContent = progress.total_sessions;
		}
	}

	function createController(root) {
		var instanceId = root.getAttribute('data-instance-id');
		var config = (window.BreathingData && window.BreathingData[instanceId]) || null;

		if (!config) {
			return;
		}

		var startButton = root.querySelector('[data-start]');
		var resetButton = root.querySelector('[data-reset]');
		var phaseLabel = root.querySelector('.stage__phase');
		var timerLabel = root.querySelector('.stage__timer');
		var statusLabel = root.querySelector('[data-status]');
		var isRunning = false;
		var remaining = config.duration;
		var intervalId = null;
		var completionSent = false;
		var phaseIndex = 0;
		var phaseRemaining = config.phases[0].duration;

		function applyPhaseVisualState(phase) {
			root.classList.remove('is-inhale');
			root.classList.remove('is-hold');
			root.classList.remove('is-exhale');
			root.style.setProperty('--phase-duration', phase.duration + 's');

			if (phase.label.toLowerCase().indexOf('hold') !== -1) {
				root.classList.add('is-hold');
				return;
			}

			if (phase.label.toLowerCase().indexOf('out') !== -1) {
				root.classList.add('is-exhale');
				return;
			}

			root.classList.add('is-inhale');
		}

		function setStatus(message) {
			if (statusLabel) {
				statusLabel.textContent = message;
			}
		}

		function setPhaseState() {
			var phase = config.phases[phaseIndex];

			if (!phaseLabel) {
				return;
			}

			phaseLabel.textContent = phase.label;
			setStatus(phase.instruction || config.strings.inProgress);
			applyPhaseVisualState(phase);
		}

		function resetUi() {
			root.classList.remove('is-running');
			root.classList.remove('is-inhale');
			root.classList.remove('is-hold');
			root.classList.remove('is-exhale');
			isRunning = false;
			remaining = config.duration;
			phaseIndex = 0;
			phaseRemaining = config.phases[0].duration;
			completionSent = false;
			timerLabel.textContent = formatTime(remaining);
			phaseLabel.textContent = config.strings.ready;
			setStatus(config.strings.intro);
			root.style.setProperty('--phase-duration', config.phases[0].duration + 's');
			startButton.disabled = false;
			startButton.textContent = config.strings.start;
			resetButton.disabled = true;

			if (intervalId) {
				window.clearInterval(intervalId);
				intervalId = null;
			}
		}

		function saveCompletion() {
			if (completionSent) {
				return;
			}

			completionSent = true;

			window.fetch(config.ajaxUrl, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
				},
				body: new URLSearchParams({
					action: 'breathing_complete',
					nonce: config.nonce
				})
			})
				.then(function (response) {
					return response.json().then(function (payload) {
						return {
							ok: response.ok,
							payload: payload
						};
					});
				})
				.then(function (result) {
					if (!result.ok || !result.payload) {
						throw new Error(config.strings.requestFailed);
					}

					if (result.payload.success && result.payload.data && result.payload.data.progress) {
						updateProgressStats(root, result.payload.data.progress);
					}

					if (result.payload.data && result.payload.data.message) {
						setStatus(result.payload.data.message);
					}
				})
				.catch(function () {
					setStatus(config.isLoggedIn ? config.strings.requestFailed : config.strings.loginPrompt);
				});
		}

		function completeSession() {
			root.classList.remove('is-running');
			root.classList.remove('is-inhale');
			root.classList.remove('is-hold');
			root.classList.remove('is-exhale');
			startButton.disabled = false;
			startButton.textContent = config.strings.reset;
			resetButton.disabled = false;
			setStatus(config.strings.complete);

			if (config.isLoggedIn) {
				saveCompletion();
			} else {
				setStatus(config.strings.loginPrompt);
			}
		}

		function tick() {
			if (!isRunning) {
				return;
			}

			remaining -= 1;
			phaseRemaining -= 1;
			timerLabel.textContent = formatTime(remaining);

			if (phaseRemaining <= 0 && remaining > 0) {
				phaseIndex = (phaseIndex + 1) % config.phases.length;
				phaseRemaining = config.phases[phaseIndex].duration;
				setPhaseState();
			}

			if (remaining <= 0) {
				window.clearInterval(intervalId);
				intervalId = null;
				isRunning = false;
				phaseLabel.textContent = config.strings.completedLabel;
				timerLabel.textContent = '00:00';
				completeSession();
			}
		}

		startButton.addEventListener('click', function () {
			if (isRunning) {
				return;
			}

			if (remaining <= 0) {
				resetUi();
			}

			isRunning = true;
			root.classList.add('is-running');
			startButton.disabled = true;
			resetButton.disabled = false;
			setStatus(config.strings.inProgress);
			setPhaseState();
			timerLabel.textContent = formatTime(remaining);

			if (intervalId) {
				window.clearInterval(intervalId);
			}

			intervalId = window.setInterval(tick, 1000);
		});

		resetButton.addEventListener('click', function () {
			resetUi();
		});

		updateProgressStats(root, config.userProgress);
		resetUi();
	}

	document.addEventListener('DOMContentLoaded', function () {
		document.querySelectorAll('[data-breathing]').forEach(createController);
	});
})();
