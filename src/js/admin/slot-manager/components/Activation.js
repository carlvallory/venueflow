import { useState, useCallback } from '@wordpress/element';
import {
    RadioControl,
    CheckboxControl,
    TextControl,
    Button,
    Notice,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';

export default function Activation({ resourceId, config, onChange }) {
    const [saving, setSaving] = useState(false);
    const [notice, setNotice] = useState(null);

    const handleSave = useCallback(async () => {
        setSaving(true);
        setNotice(null);
        try {
            await apiFetch({
                path: '/venueflow/v1/admin/resource/config',
                method: 'POST',
                data: {
                    resource_id: resourceId,
                    selector_type: config.selectorType || 'calendar',
                    show_availability: config.showAvailability ?? true,
                    availability_threshold: config.availabilityThreshold ?? 5,
                },
            });
            setNotice({ status: 'success', message: __('Settings saved.', 'venueflow') });
        } catch (err) {
            setNotice({
                status: 'error',
                message: err.message || __('Failed to save settings.', 'venueflow'),
            });
        } finally {
            setSaving(false);
        }
    }, [resourceId, config]);

    return (
        <div>
            <div className="venueflow-section-title">
                {__('Selector Settings', 'venueflow')}
            </div>

            {notice && (
                <Notice
                    status={notice.status}
                    isDismissible
                    onDismiss={() => setNotice(null)}
                >
                    {notice.message}
                </Notice>
            )}

            <RadioControl
                label={__('Frontend selector type', 'venueflow')}
                selected={config.selectorType || 'calendar'}
                options={[
                    { label: __('Calendar + time slots', 'venueflow'), value: 'calendar' },
                    { label: __('Cascading dropdowns', 'venueflow'), value: 'dropdown' },
                ]}
                onChange={(value) => onChange({ selectorType: value })}
            />

            <CheckboxControl
                label={__('Show availability to customers', 'venueflow')}
                checked={config.showAvailability ?? true}
                onChange={(value) => onChange({ showAvailability: value })}
            />

            {config.showAvailability && (
                <TextControl
                    label={__('Low availability threshold', 'venueflow')}
                    help={__('Show "Last spots" when remaining is at or below this number', 'venueflow')}
                    type="number"
                    min={1}
                    value={config.availabilityThreshold ?? 5}
                    onChange={(value) =>
                        onChange({ availabilityThreshold: parseInt(value, 10) || 5 })
                    }
                />
            )}

            <Button variant="primary" isBusy={saving} onClick={handleSave}>
                {__('Save settings', 'venueflow')}
            </Button>
        </div>
    );
}
