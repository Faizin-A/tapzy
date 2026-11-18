const editableProfileFields = [
    'name',
    'description',
    'phone',
    'address',
    'google_maps_url',
    'avg_service_time',
    'queue_prefix',
    'ordering_mode',
];

const nullableProfileFields = new Set(['description', 'phone', 'address', 'google_maps_url']);

export function toProfilePayload(form) {
    return Object.fromEntries(editableProfileFields.map((field) => {
        const value = form[field];
        return [field, nullableProfileFields.has(field) && value === '' ? null : value];
    }));
}
