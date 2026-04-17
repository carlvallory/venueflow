import { useState, useEffect } from '@wordpress/element';
import {
    Button,
    TextControl,
    SelectControl,
    Spinner,
    Notice,
    CheckboxControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';

export default function SlotTable({ resourceId, refreshKey }) {
    const [slots, setSlots] = useState([]);
    const [loading, setLoading] = useState(false);
    const [dateFrom, setDateFrom] = useState('');
    const [dateTo, setDateTo] = useState('');
    const [selected, setSelected] = useState([]);
    const [editingId, setEditingId] = useState(null);
    const [editData, setEditData] = useState({});
    const [notice, setNotice] = useState(null);

    useEffect(() => {
        fetchSlots();
    }, [resourceId, refreshKey]);

    async function fetchSlots() {
        setLoading(true);
        try {
            const from = dateFrom || '1970-01-01';
            const to = dateTo || '2099-12-31';
            const result = await apiFetch({
                path: `/venueflow/v1/admin/slots?resource_id=${resourceId}&from=${from}&to=${to}`,
            });
            setSlots(result);
        } catch (err) {
            setNotice({ status: 'error', message: err.message });
        } finally {
            setLoading(false);
        }
    }

    function startEdit(slot) {
        setEditingId(slot.slot_id);
        setEditData({
            max_capacity: slot.max_capacity,
            status: slot.status,
        });
    }

    async function saveEdit(slotId) {
        try {
            await apiFetch({
                path: `/venueflow/v1/admin/slots/${slotId}`,
                method: 'PUT',
                data: editData,
            });
            setEditingId(null);
            fetchSlots();
        } catch (err) {
            setNotice({ status: 'error', message: err.message });
        }
    }

    async function deleteSlot(slotId) {
        try {
            const result = await apiFetch({
                path: `/venueflow/v1/admin/slots/${slotId}`,
                method: 'DELETE',
            });
            if (result.deleted) {
                fetchSlots();
            }
        } catch (err) {
            setNotice({ status: 'error', message: err.message });
        }
    }

    async function bulkDelete() {
        if (selected.length === 0) return;
        try {
            const result = await apiFetch({
                path: '/venueflow/v1/admin/slots/bulk-delete',
                method: 'POST',
                data: { slot_ids: selected },
            });
            setNotice({
                status: 'success',
                message: `${result.deleted} deleted, ${result.skipped} skipped (have bookings).`,
            });
            setSelected([]);
            fetchSlots();
        } catch (err) {
            setNotice({ status: 'error', message: err.message });
        }
    }

    function toggleSelect(id) {
        setSelected((prev) =>
            prev.includes(id) ? prev.filter((s) => s !== id) : [...prev, id]
        );
    }

    function toggleAll() {
        if (selected.length === slots.length) {
            setSelected([]);
        } else {
            setSelected(slots.map((s) => s.slot_id));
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

            <div className="venueflow-config-row" style={{ marginBottom: '12px' }}>
                <TextControl
                    label={__('From', 'venueflow')}
                    type="date"
                    value={dateFrom}
                    onChange={setDateFrom}
                />
                <TextControl
                    label={__('To', 'venueflow')}
                    type="date"
                    value={dateTo}
                    onChange={setDateTo}
                />
                <Button variant="secondary" onClick={fetchSlots}>
                    {__('Filter', 'venueflow')}
                </Button>
                {selected.length > 0 && (
                    <Button isDestructive variant="secondary" onClick={bulkDelete}>
                        {__('Delete selected', 'venueflow')} ({selected.length})
                    </Button>
                )}
            </div>

            {loading ? (
                <Spinner />
            ) : slots.length === 0 ? (
                <p>{__('No slots found.', 'venueflow')}</p>
            ) : (
                <table className="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <td style={{ width: '30px' }}>
                                <CheckboxControl
                                    checked={selected.length === slots.length && slots.length > 0}
                                    onChange={toggleAll}
                                />
                            </td>
                            <th>{__('Date', 'venueflow')}</th>
                            <th>{__('Start', 'venueflow')}</th>
                            <th>{__('End', 'venueflow')}</th>
                            <th>{__('Capacity', 'venueflow')}</th>
                            <th>{__('Booked', 'venueflow')}</th>
                            <th>{__('Status', 'venueflow')}</th>
                            <th>{__('Actions', 'venueflow')}</th>
                        </tr>
                    </thead>
                    <tbody>
                        {slots.map((slot) => (
                            <tr key={slot.slot_id}>
                                <td>
                                    <CheckboxControl
                                        checked={selected.includes(slot.slot_id)}
                                        onChange={() => toggleSelect(slot.slot_id)}
                                    />
                                </td>
                                <td>{slot.event_date}</td>
                                <td>{slot.start_time}</td>
                                <td>{slot.end_time || '\u2014'}</td>
                                <td>
                                    {editingId === slot.slot_id ? (
                                        <TextControl
                                            type="number"
                                            min={1}
                                            value={editData.max_capacity}
                                            onChange={(v) =>
                                                setEditData((d) => ({
                                                    ...d,
                                                    max_capacity: parseInt(v, 10),
                                                }))
                                            }
                                        />
                                    ) : (
                                        slot.max_capacity
                                    )}
                                </td>
                                <td>{slot.booked_count}</td>
                                <td>
                                    {editingId === slot.slot_id ? (
                                        <SelectControl
                                            value={editData.status}
                                            options={[
                                                { label: __('Open', 'venueflow'), value: 'open' },
                                                { label: __('Closed', 'venueflow'), value: 'closed' },
                                            ]}
                                            onChange={(v) =>
                                                setEditData((d) => ({ ...d, status: v }))
                                            }
                                        />
                                    ) : (
                                        slot.status
                                    )}
                                </td>
                                <td>
                                    {editingId === slot.slot_id ? (
                                        <>
                                            <Button
                                                variant="primary"
                                                size="small"
                                                onClick={() => saveEdit(slot.slot_id)}
                                            >
                                                {__('Save', 'venueflow')}
                                            </Button>{' '}
                                            <Button
                                                variant="tertiary"
                                                size="small"
                                                onClick={() => setEditingId(null)}
                                            >
                                                {__('Cancel', 'venueflow')}
                                            </Button>
                                        </>
                                    ) : (
                                        <>
                                            <Button
                                                variant="tertiary"
                                                size="small"
                                                onClick={() => startEdit(slot)}
                                            >
                                                {__('Edit', 'venueflow')}
                                            </Button>{' '}
                                            <Button
                                                isDestructive
                                                variant="tertiary"
                                                size="small"
                                                onClick={() => deleteSlot(slot.slot_id)}
                                            >
                                                {__('Delete', 'venueflow')}
                                            </Button>
                                        </>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
        </div>
    );
}
