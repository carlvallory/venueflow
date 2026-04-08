import { createRoot } from '@wordpress/element';
import SlotManager from './components/SlotManager';
import '../../../css/admin/slot-manager.scss';

document.addEventListener('DOMContentLoaded', () => {
    const container = document.getElementById('venueflow-slot-manager');
    if (!container) {
        return;
    }

    const productId = parseInt(container.dataset.productId, 10) || 0;
    const initialConfig = JSON.parse(container.dataset.config || '{}');

    const root = createRoot(container);
    root.render(
        <SlotManager productId={productId} initialConfig={initialConfig} />
    );
});
