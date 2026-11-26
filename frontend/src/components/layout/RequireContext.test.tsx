import { render, screen } from '@testing-library/react'
import { beforeEach, describe, expect, it } from 'vitest'
import { useContextStore } from '@/stores/contextStore'
import { RequireContext } from './RequireContext'

describe('RequireContext', () => {
  beforeEach(() => useContextStore.getState().reinitialiser())

  it("affiche l'écran vide sans contexte", () => {
    render(<RequireContext>contenu protégé</RequireContext>)
    expect(screen.getByText('Aucun dossier ouvert')).toBeInTheDocument()
    expect(screen.queryByText('contenu protégé')).not.toBeInTheDocument()
  })

  it("affiche l'écran vide avec une entreprise mais sans exercice", () => {
    useContextStore.getState().choisirEntreprise({ id: 1, code: 'D1', raison_sociale: 'X', couleur: null })
    render(<RequireContext>contenu protégé</RequireContext>)
    expect(screen.queryByText('contenu protégé')).not.toBeInTheDocument()
  })

  it('affiche le contenu quand le contexte est complet', () => {
    const s = useContextStore.getState()
    s.choisirEntreprise({ id: 1, code: 'D1', raison_sociale: 'X', couleur: null })
    s.choisirExercice({ id: 2, code: '2026', date_debut: '2026-01-01', date_fin: '2026-12-31', statut: 'ouvert' })
    render(<RequireContext>contenu protégé</RequireContext>)
    expect(screen.getByText('contenu protégé')).toBeInTheDocument()
  })
})
