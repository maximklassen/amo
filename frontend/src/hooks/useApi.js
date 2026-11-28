import { useEffect, useState } from 'react';

// Lädt einmal beim ersten Rendern. setData für lokale Änderungen nach Speichern o. Ä.
// data ist bis zum Laden undefined, daher Standardwert beim Destrukturieren: { data: items = [] }
export function useApi(request) {
    const [data, setData] = useState();
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    useEffect(() => {
        request()
            .then(setData)
            .catch((err) => setError(err.message))
            .finally(() => setLoading(false));
    }, []);

    return { data, setData, loading, error };
}
