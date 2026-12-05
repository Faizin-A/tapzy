export function emptyStoreForm() {
    return {
        name: '',
        slug: '',
        phone: '',
        address: '',
        google_maps_url: '',
        description: '',
        avg_service_time: 10,
        queue_prefix: 'A',
        ordering_mode: 'queue_and_order',
        expires_at: '',
    };
}
