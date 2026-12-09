import { useCallback, useEffect, useState } from 'react'
import api from '../api/axios'
import { useSchoolActivity } from './useSchoolActivity'

// The school's evaluation criteria ({ default, sets, can_edit }), kept live:
// when an instructor changes them, every open page refetches.
export function useEvaluationCriteria() {
  const [data, setData] = useState(null)
  const [loading, setLoading] = useState(true)
  const load = useCallback(() => api.get('/evaluation-criteria')
    .then(res => setData(res.data)).catch(() => {}).finally(() => setLoading(false)), [])
  useEffect(() => { load() }, [load])
  useSchoolActivity(['evaluation_criteria'], load)
  return { data, loading, reload: load }
}
