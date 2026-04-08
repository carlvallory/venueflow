import { RadioControl, CheckboxControl, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

export default function Activation({ resourceId, config, onChange }) {
    return (
        <div>
            <div className="venueflow-section-title">
                {__('Selector Settings', 'venueflow')}
            </div>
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
                    onChange={(value) => onChange({ availabilityThreshold: parseInt(value, 10) || 5 })}
                />
            )}
        </div>
    );
}
