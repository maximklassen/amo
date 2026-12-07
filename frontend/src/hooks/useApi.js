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
        // Absichtlich nur beim ersten Rendern laden: request ist eine feste API-Funktion
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return { data, setData, loading, error };
}
