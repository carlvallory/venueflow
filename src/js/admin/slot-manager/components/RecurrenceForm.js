import { useState } from '@wordpress/element';
import {
    Button,
    TextControl,
    CheckboxControl,
    Notice,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';

const DAYS = [
    { label: __('Mon', 'venueflow'), value: 1 },
    { label: __('Tue', 'venueflow'), value: 2 },
    { label: __('Wed', 'venueflow'), value: 3 },
    { label: __('Thu', 'venueflow'), value: 4 },
    { label: __('Fri', 'venueflow'), value: 5 },
    { label: __('Sat', 'venueflow'), value: 6 },
    { label: __('Sun', 'venueflow'), value: 7 },
];

export default function RecurrenceForm({ resourceId, onGenerated }) {
    const [rules, setRules] = useState([createEmptyRule()]);
    const [loading, setLoading] = useState(false);
    const [notice, setNotice] = useState(null);

    function createEmptyRule() {
        return {
            dateFrom: '',
            dateTo: '',
            daysOfWeek: [],
            times: [{ start: '', end: '' }],
            maxCapacity: 60,
        };
    }

    function updateRule(index, field, value) {
        setRules((prev) => {
            const updated = [...prev];
            updated[index] = { ...updated[index], [field]: value };
            return updated;
        });
    }

    function toggleDay(ruleIndex, day) {
        setRules((prev) => {
            const updated = [...prev];
            const rule = { ...updated[ruleIndex] };
            const days = [...rule.daysOfWeek];
            const idx = days.indexOf(day);
            if (idx === -1) {
                days.push(day);
            } else {
                days.splice(idx, 1);
            }
            rule.daysOfWeek = days.sort();
            updated[ruleIndex] = rule;
            return updated;
        });
    }

    function updateTime(ruleIndex, timeIndex, field, value) {
        setRules((prev) => {
            const updated = [...prev];
            const rule = { ...updated[ruleIndex] };
            const times = [...rule.times];
            times[timeIndex] = { ...times[timeIndex], [field]: value };
            rule.times = times;
            updated[ruleIndex] = rule;
            return updated;
        });
    }

    function addTime(ruleIndex) {
        setRules((prev) => {
            const updated = [...prev];
            const rule = { ...updated[ruleIndex] };
            rule.times = [...rule.times, { start: '', end: '' }];
            updated[ruleIndex] = rule;
            return updated;
        });
    }

    function removeTime(ruleIndex, timeIndex) {
        setRules((prev) => {
            const updated = [...prev];
            const rule = { ...updated[ruleIndex] };
            rule.times = rule.times.filter((_, i) => i !== timeIndex);
            updated[ruleIndex] = rule;
            return updated;
        });
    }

    function addRule() {
        setRules((prev) => [...prev, createEmptyRule()]);
    }

    function removeRule(index) {
        setRules((prev) => prev.filter((_, i) => i !== index));
    }

    async function handleGenerate() {
        setLoading(true);
        setNotice(null);
        let totalCreated = 0;

        try {
            for (const rule of rules) {
                const response = await apiFetch({
                    path: '/venueflow/v1/admin/slots/bulk',
                    method: 'POST',
                    data: {
                        resource_id: resourceId,
                        date_from: rule.dateFrom,
                        date_to: rule.dateTo,
                        days_of_week: rule.daysOfWeek,
                        times: rule.times,
                        max_capacity: rule.maxCapacity,
                    },
                });
                totalCreated += response.created;
            }

            setNotice({
                status: 'success',
                message: `${totalCreated} slots created.`,
            });
            onGenerated();
        } catch (err) {
            setNotice({
                status: 'error',
                message: err.message || __('Failed to generate slots.', 'venueflow'),
            });
        } finally {
            setLoading(false);
        }
    }

    return (
        <div>
            {notice && (
                <Notice
                    status={notice.status}
                    isDismissible
                    onDismiss={() => setNotice(null)}
                >
                    {notice.message}
                </Notice>
            )}

            {rules.map((rule, ri) => (
                <div
                    key={ri}
                    style={{
                        border: '1px solid #ddd',
                        padding: '12px',
                        marginBottom: '12px',
                        borderRadius: '4px',
                    }}
                >
                    <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
                        <strong>{__('Rule', 'venueflow')} {ri + 1}</strong>
                        {rules.length > 1 && (
                            <Button
                                isDestructive
                                variant="tertiary"
                                size="small"
                                onClick={() => removeRule(ri)}
                            >
                                {__('Remove', 'venueflow')}
                            </Button>
                        )}
                    </div>

                    <div className="venueflow-config-row">
                        <TextControl
                            label={__('From', 'venueflow')}
                            type="date"
                            value={rule.dateFrom}
                            onChange={(v) => updateRule(ri, 'dateFrom', v)}
                        />
                        <TextControl
                            label={__('To', 'venueflow')}
                            type="date"
                            value={rule.dateTo}
                            onChange={(v) => updateRule(ri, 'dateTo', v)}
                        />
                    </div>

                    <div style={{ marginBottom: '8px' }}>
                        <label style={{ display: 'block', marginBottom: '4px', fontWeight: 600 }}>
                            {__('Days of week', 'venueflow')}
                        </label>
                        <div style={{ display: 'flex', gap: '8px', flexWrap: 'wrap' }}>
                            {DAYS.map((day) => (
                                <CheckboxControl
                                    key={day.value}
                                    label={day.label}
                                    checked={rule.daysOfWeek.includes(day.value)}
                                    onChange={() => toggleDay(ri, day.value)}
                                />
                            ))}
                        </div>
                    </div>

                    <div style={{ marginBottom: '8px' }}>
                        <label style={{ display: 'block', marginBottom: '4px', fontWeight: 600 }}>
                            {__('Time slots', 'venueflow')}
                        </label>
                        {rule.times.map((time, ti) => (
                            <div key={ti} className="venueflow-config-row">
                                <TextControl
                                    label={__('Start', 'venueflow')}
                                    type="time"
                                    value={time.start}
                                    onChange={(v) => updateTime(ri, ti, 'start', v)}
                                />
                                <TextControl
                                    label={__('End', 'venueflow')}
                                    type="time"
                                    value={time.end}
                                    onChange={(v) => updateTime(ri, ti, 'end', v)}
                                />
                                {rule.times.length > 1 && (
                                    <Button
                                        isDestructive
                                        variant="tertiary"
                                        size="small"
                                        onClick={() => removeTime(ri, ti)}
                                    >
                                        ✕
                                    </Button>
                                )}
                            </div>
                        ))}
                        <Button variant="secondary" size="small" onClick={() => addTime(ri)}>
                            {__('+ Add time', 'venueflow')}
                        </Button>
                    </div>

                    <TextControl
                        label={__('Capacity per slot', 'venueflow')}
                        type="number"
                        min={1}
                        value={rule.maxCapacity}
                        onChange={(v) => updateRule(ri, 'maxCapacity', parseInt(v, 10) || 60)}
                    />
                </div>
            ))}

            <div style={{ display: 'flex', gap: '8px' }}>
                <Button variant="secondary" onClick={addRule}>
                    {__('+ Add rule', 'venueflow')}
                </Button>
                <Button variant="primary" isBusy={loading} onClick={handleGenerate}>
                    {__('Generate slots', 'venueflow')}
                </Button>
            </div>
        </div>
    );
}
