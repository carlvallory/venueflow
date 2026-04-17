/**
 * VenueFlow Frontend Slot Selector — Interactivity API store.
 *
 * Security note: All data rendered via DOM manipulation comes from
 * the plugin's own REST API (dates, times, slot IDs, numeric counts).
 * No user-supplied HTML is rendered. Values are interpolated into
 * safe attribute/text contexts only.
 */
import { store, getElement } from '@wordpress/interactivity';
import '../../../css/frontend/slot-selector.scss';

store('venueflow', {
    actions: {
        selectDate(event) {
            const el = getElement();
            const date =
                el.ref.dataset?.date || event?.target?.value || null;

            const { state } = store('venueflow');
            if (!date) {
                state.selectedDate = null;
                state.selectedSlotId = null;
                return;
            }

            state.selectedDate = date;
            state.selectedSlotId = null;
        },

        selectSlot(event) {
            const el = getElement();
            const slotId = parseInt(
                el.ref.dataset?.slotId || event?.target?.value || '0',
                10
            );

            const { state } = store('venueflow');
            state.selectedSlotId = slotId || null;
        },

        async navigateMonth() {
            const el = getElement();
            const direction = el.ref.dataset?.direction;
            const { state } = store('venueflow');
            const [year, month] = state.currentMonth.split('-').map(Number);

            let newYear = year;
            let newMonth = month;

            if (direction === 'prev') {
                newMonth--;
                if (newMonth < 1) {
                    newMonth = 12;
                    newYear--;
                }
            } else {
                newMonth++;
                if (newMonth > 12) {
                    newMonth = 1;
                    newYear++;
                }
            }

            const mm = String(newMonth).padStart(2, '0');
            state.currentMonth = `${newYear}-${mm}`;
            state.selectedDate = null;
            state.selectedSlotId = null;
            state.loading = true;

            try {
                const lastDay = new Date(newYear, newMonth, 0).getDate();
                const from = `${newYear}-${mm}-01`;
                const to = `${newYear}-${mm}-${String(lastDay).padStart(2, '0')}`;

                const apiRoot = window.venueflowSettings?.apiRoot ?? '/wp-json/venueflow/v1';
                const response = await fetch(
                    `${apiRoot}/availability/${state.resourceId}?from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}`
                );
                const slots = await response.json();

                state.slots = slots.map((s) => ({
                    slotId: s.slot_id,
                    eventDate: s.event_date,
                    startTime: s.start_time,
                    remaining: (s.max_capacity || 0) - (s.booked_count || 0),
                    status: s.status,
                }));
            } catch (err) {
                // Silently fail — calendar stays on current data
            } finally {
                state.loading = false;
            }
        },
    },

    callbacks: {
        renderCalendarGrid() {
            const el = getElement();
            const container = el.ref;
            if (!container) return;

            const { state } = store('venueflow');
            const [year, month] = state.currentMonth.split('-').map(Number);
            const firstDay = new Date(year, month - 1, 1);
            const lastDay = new Date(year, month, 0).getDate();
            let startDow = firstDay.getDay();
            if (startDow === 0) startDow = 7; // ISO: Mon=1

            const dayNames = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
            const slotDates = new Set(
                state.slots
                    .filter((s) => s.status === 'open')
                    .map((s) => s.eventDate)
            );

            // Clear and rebuild using DOM methods
            container.replaceChildren();

            dayNames.forEach((name) => {
                const header = document.createElement('div');
                header.className = 'venueflow-day-header';
                header.textContent = name;
                container.appendChild(header);
            });

            for (let i = 1; i < startDow; i++) {
                const empty = document.createElement('div');
                empty.className = 'venueflow-day empty';
                container.appendChild(empty);
            }

            for (let d = 1; d <= lastDay; d++) {
                const dd = String(d).padStart(2, '0');
                const mm = String(month).padStart(2, '0');
                const dateStr = `${year}-${mm}-${dd}`;
                const hasSlots = slotDates.has(dateStr);
                const isSelected = state.selectedDate === dateStr;

                const dayEl = document.createElement('div');
                dayEl.className = 'venueflow-day';
                if (hasSlots) dayEl.classList.add('has-slots');
                if (isSelected) dayEl.classList.add('selected');
                if (!hasSlots) dayEl.classList.add('disabled');
                dayEl.dataset.date = dateStr;
                dayEl.textContent = String(d);

                if (hasSlots) {
                    dayEl.addEventListener('click', () => {
                        const { state: s } = store('venueflow');
                        s.selectedDate = dateStr;
                        s.selectedSlotId = null;
                    });
                }

                container.appendChild(dayEl);
            }
        },

        renderTimePills() {
            const el = getElement();
            const container = el.ref;
            if (!container) return;

            const { state } = store('venueflow');
            container.replaceChildren();

            if (!state.selectedDate) return;

            const daySlots = state.slots.filter(
                (s) => s.eventDate === state.selectedDate && s.status === 'open'
            );

            if (daySlots.length === 0) {
                const p = document.createElement('p');
                p.style.color = '#999';
                p.textContent = 'No available times for this date.';
                container.appendChild(p);
                return;
            }

            daySlots.forEach((slot) => {
                const isSoldOut = slot.remaining <= 0;

                if (isSoldOut && !state.showAvailability) return;

                const isSelected = state.selectedSlotId === slot.slotId;
                const pill = document.createElement('div');
                pill.className = 'venueflow-pill';
                if (isSelected) pill.classList.add('selected');
                if (isSoldOut) pill.classList.add('sold-out');
                pill.dataset.slotId = String(slot.slotId);

                const time = slot.startTime.substring(0, 5);
                pill.textContent = time;

                if (state.showAvailability && !isSoldOut) {
                    const badge = document.createElement('span');
                    badge.className = 'venueflow-availability';
                    if (slot.remaining <= state.availabilityThreshold) {
                        badge.classList.add('low');
                        badge.textContent = ` (${slot.remaining} left)`;
                    } else {
                        badge.classList.add('available');
                        badge.textContent = ' Available';
                    }
                    pill.appendChild(badge);
                }

                if (!isSoldOut) {
                    pill.addEventListener('click', () => {
                        const { state: s } = store('venueflow');
                        s.selectedSlotId = slot.slotId;
                    });
                }

                container.appendChild(pill);
            });
        },

        renderDateOptions() {
            const el = getElement();
            const select = el.ref;
            if (!select || select.tagName !== 'SELECT') return;

            const { state } = store('venueflow');

            // Preserve the first default option, remove the rest
            while (select.options.length > 1) {
                select.remove(1);
            }

            const dates = [
                ...new Set(
                    state.slots
                        .filter((s) => s.status === 'open')
                        .map((s) => s.eventDate)
                ),
            ].sort();

            dates.forEach((date) => {
                const slotsForDate = state.slots.filter(
                    (s) => s.eventDate === date && s.status === 'open'
                );
                const allSoldOut = slotsForDate.every((s) => s.remaining <= 0);
                if (allSoldOut && !state.showAvailability) return;

                const option = document.createElement('option');
                option.value = date;
                option.textContent = date;
                if (state.selectedDate === date) option.selected = true;
                select.appendChild(option);
            });
        },

        renderTimeOptions() {
            const el = getElement();
            const select = el.ref;
            if (!select || select.tagName !== 'SELECT') return;

            const { state } = store('venueflow');

            while (select.options.length > 1) {
                select.remove(1);
            }

            if (!state.selectedDate) return;

            const daySlots = state.slots.filter(
                (s) => s.eventDate === state.selectedDate && s.status === 'open'
            );

            daySlots.forEach((slot) => {
                const isSoldOut = slot.remaining <= 0;
                if (isSoldOut && !state.showAvailability) return;

                const time = slot.startTime.substring(0, 5);
                let label = time;

                if (state.showAvailability) {
                    if (isSoldOut) {
                        label += ' \u2014 Sold out';
                    } else if (slot.remaining <= state.availabilityThreshold) {
                        label += ` \u2014 ${slot.remaining} left`;
                    }
                }

                const option = document.createElement('option');
                option.value = String(slot.slotId);
                option.textContent = label;
                if (isSoldOut) option.disabled = true;
                if (state.selectedSlotId === slot.slotId) option.selected = true;
                select.appendChild(option);
            });
        },
    },
});
