import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import api from '../../api/axios'
import { useAuth } from '../../context/AuthContext'
import Icon from '../../components/Icon'

// Shown until the account's email address is verified (the API blocks
// everything else). Moves on by itself the moment the link is opened, even
// on another device: the backend pings account.changed and AuthContext
// refetches /me. The 60-second check is only a fallback.
export default function VerifyEmailPending() {
  const { user, refreshUser, logout } = useAuth()
  const navigate = useNavigate()
  const [sending, setSending] = useState(false)
  const [note, setNote] = useState(null)

  useEffect(() => {
    refreshUser() // a stale saved profile may just need refreshing
    const id = setInterval(refreshUser, 60_000)
    return () => clearInterval(id)
  }, [refreshUser])

  const resend = async () => {
    setSending(true)
    setNote(null)
    try {
      const res = await api.post('/email/resend')
      setNote({ ok: true, text: res.data.message })
    } catch (err) {
      setNote({
        ok: false,
        text: err.response?.status === 429
          ? 'Please wait a minute before asking for another link.'
          : err.response?.data?.message || 'Could not send the email. Please try again.',
      })
    } finally {
      setSending(false)
    }
  }

  const signOut = async () => {
    await logout()
    navigate('/login')
  }

  return (
    <div style={{ minHeight: '100vh', background: '#0a1f44', display: 'flex', alignItems: 'center', justifyContent: 'center', fontFamily: "'Segoe UI', sans-serif", padding: '20px' }}>
      <div style={{ background: '#fff', borderRadius: '16px', padding: '32px', width: '100%', maxWidth: '440px', boxShadow: '0 24px 60px rgba(0,0,0,0.3)' }}>
        <div style={{ fontSize: '32px', marginBottom: '8px' }}><Icon name="mail" /></div>
        <div style={{ fontSize: '20px', fontWeight: 800, color: '#0a1f44', marginBottom: '8px' }}>Verify your email address</div>
        <div style={{ fontSize: '13px', color: '#64748b', lineHeight: 1.6, marginBottom: '16px' }}>
          We sent a verification link to <strong style={{ color: '#0a1f44' }}>{user?.email}</strong>.
          Open it to finish setting up your account. The link expires in 24 hours and works once.
          This page continues by itself once you've verified.
        </div>
        <div style={{ fontSize: '12px', color: '#94a3b8', lineHeight: 1.6, marginBottom: '18px' }}>
          Can't find it? Check your Spam or Promotions folder. The email comes from ThesisGuard.
        </div>
        {note && (
          <div role="status" style={{ fontSize: '12px', padding: '10px 12px', borderRadius: '10px', marginBottom: '12px', lineHeight: 1.5,
            ...(note.ok ? { background: '#dcfce7', color: '#166534' } : { background: '#fee2e2', color: '#991b1b' }) }}>
            {note.text}
          </div>
        )}
        <button onClick={resend} disabled={sending}
          style={{ width: '100%', padding: '12px', background: 'linear-gradient(135deg,#0a1f44,#1040a0)', color: '#fff', border: 'none', borderRadius: '10px', fontSize: '14px', fontWeight: 700, cursor: 'pointer', opacity: sending ? 0.7 : 1 }}>
          {sending ? 'Sending…' : 'Send a new link'}
        </button>
        <button onClick={signOut}
          style={{ width: '100%', padding: '10px', marginTop: '10px', background: '#fff', color: '#dc2626', border: '1.5px solid #fecaca', borderRadius: '10px', fontSize: '13px', fontWeight: 600, cursor: 'pointer' }}>
          Sign out
        </button>
      </div>
    </div>
  )
}
