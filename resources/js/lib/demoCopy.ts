import { locale, tr } from "@/lib/i18n";

export function euro(value: number) {
  return value.toLocaleString(locale.value, {
    style: "currency",
    currency: "EUR",
    minimumFractionDigits: 0,
    maximumFractionDigits: 2,
  });
}

export function eventDate(date: string) {
  return new Date(date + "T12:00:00").toLocaleDateString(locale.value, {
    dateStyle: "long",
  });
}

export function tierName(name: string) {
  if (name === "General")
    return tr('General Admission', 'Acces general', 'Entrada general', 'Entrée générale');
  if (name === "Early Bird")
    return tr('Early Bird', 'Vânzare anticipată', 'Venta anticipada', 'Prévente');
  return name;
}

export function demoError(error: unknown) {
  switch (error instanceof Error ? error.message : "") {
    case "Introdu un oraș.":
      return tr('Enter a city.', 'Introdu un oraș.', 'Introduce una ciudad.', 'Indiquez une ville.');
    case "Categoria este epuizată.":
      return tr('This tier is sold out.', 'Categoria este epuizată.', 'Esta categoría está agotada.', 'Cette catégorie est complète.');
    case "Concert anulat.":
      return tr('Concert cancelled.', 'Concert anulat.', 'Concierto cancelado.', 'Concert annulé.');
    case "API indisponibil.":
      return tr('API unavailable.', 'API indisponibil.', 'API no disponible.', 'API indisponible.');
    default:
      return tr(
        'Request failed. Try again.',
        'Cererea a eșuat. Încearcă din nou.',
        'Error en la solicitud. Inténtalo de nuevo.',
        'Échec de la demande. Réessayez.',
      );
  }
}
