import { useEffect, useRef, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import api from '../api/axios'
import { useAuth } from '../context/AuthContext'
import logo from '../assets/capstoneguard.png'

// Opened from the link in the verification email. Posts the token once;
// the backend checks it (single use, expires after 24 hours).
export default function VerifyEmail() {
  const navigate = useNavigate()
  const { user, refreshUser } = useAuth()
  const [params] = useSearchParams()
  const email = params.get('email') || ''
  const token = params.get('token') || ''
  const [state, setState] = useState(email && token ? 'checking' : 'invalid')
  const [message, setMessage] = useState(email && token ? '' : 'This verification link is incomplete. Open the latest email from ThesisGuard, or sign in and send a new link.')
  const sent = useRef(false)

  useEffect(() => {
    if (sent.current || !email || !token) return
    sent.current = true // React dev mode runs effects twice; the link is single-use
    api.post('/email/verify', { email, token })
      .then(res => {
        setState('ok')
        setMessage(res.data.message)
        if (user) refreshUser()
      })
      .catch(err => {
        setState(err.response?.data?.status === 'expired' ? 'expired' : 'invalid')
        setMessage(err.response?.data?.message || 'This verification link is not valid.')
      })
  }, [email, token]) // eslint-disable-line react-hooks/exhaustive-deps -- runs once per link

  const ok = state === 'ok'
  return (
    <div style={S.page}>
      <div style={S.card}>
        <img src={logo} alt="ThesisGuard" style={{ width: '64px', borderRadius: '12px', marginBottom: '14px' }} />
        <div style={S.title}>
          {state === 'checking' ? 'Verifying your email…' : ok ? 'Email verified' : state === 'expired' ? 'Link expired' : 'Link not valid'}
        </div>
        {state !== 'checking' && (
          <div role="status" style={{ ...S.box, ...(ok ? S.okBox : S.errBox) }}>{message}</div>
        )}
        {state !== 'checking' && (
          <button onClick={() => navigate(user ? '/dashboard' : '/login')} style={S.button}>
            {user ? 'Continue to ThesisGuard' : ok ? 'Sign in' : 'Go to sign in'}
          </button>
        )}
      </div>
    </div>
  )
}

const S = {
  page: { minHeight: '100vh', background: '#0a1f44', display: 'flex', alignItems: 'center', justifyContent: 'center', fontFamily: "'Segoe UI', sans-serif", padding: '20px' },
  card: { background: '#fff', borderRadius: '16px', padding: '36px', width: '100%', maxWidth: '420px', boxShadow: '0 24px 60px rgba(0,0,0,0.3)', textAlign: 'center' },
  title: { fontSize: '20px', fontWeight: 800, color: '#0a1f44', marginBottom: '14px' },
  box: { fontSize: '13px', lineHeight: 1.6, padding: '12px 14px', borderRadius: '10px', marginBottom: '18px', textAlign: 'left' },
  okBox: { background: '#dcfce7', color: '#166534' },
  errBox: { background: '#fee2e2', color: '#991b1b' },
  button: { width: '100%', padding: '12px', background: 'linear-gradient(135deg,#0a1f44,#1040a0)', color: '#fff', border: 'none', borderRadius: '10px', fontSize: '14px', fontWeight: 700, cursor: 'pointer' },
}
