import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import Activation from './Activation';
import RecurrenceForm from './RecurrenceForm';
import SlotTable from './SlotTable';

export default function SlotManager({ productId, initialConfig }) {
    const [config, setConfig] = useState(initialConfig);
    const [refreshKey, setRefreshKey] = useState(0);

    const resourceId = config.resourceId || 0;

    const handleConfigChange = (newConfig) => {
        setConfig((prev) => ({ ...prev, ...newConfig }));
    };

    const handleSlotsGenerated = () => {
        setRefreshKey((k) => k + 1);
    };

    if (!resourceId) {
        return (
            <div className="venueflow-slot-manager">
                <p>{__('Save the product with VenueFlow activated to manage slots.', 'venueflow')}</p>
            </div>
        );
    }

    return (
        <div className="venueflow-slot-manager">
            <div className="venueflow-section">
                <Activation
                    resourceId={resourceId}
                    config={config}
                    onChange={handleConfigChange}
                />
            </div>
            <div className="venueflow-section">
                <div className="venueflow-section-title">
                    {__('Generate Slots', 'venueflow')}
                </div>
                <RecurrenceForm
                    resourceId={resourceId}
                    onGenerated={handleSlotsGenerated}
                />
            </div>
            <div className="venueflow-section">
                <div className="venueflow-section-title">
                    {__('Existing Slots', 'venueflow')}
                </div>
                <SlotTable
                    resourceId={resourceId}
                    refreshKey={refreshKey}
                />
            </div>
        </div>
    );
}
