import {getAppLocale} from "../../Shared/Locale.js";

export function getEssential() {

    return {
        withMenu: window?.withMenu ?? true,
        ownerApp: window?.ownerApp ?? null,
        company: window?.company ?? null,
        branch: window?.branch ?? null,
        captchaSiteKey: window?.captchaSiteKey ?? "",
        publicAttendanceAccess: window?.publicAttendanceAccess ?? null
    };

}

export function isDefined({value}) {

    return value != "" && value != null && value != undefined;

}

export function legibleFormatDate({dateString = null, type = "datetime"}) {

    try {

        if (!dateString) throw new Error("Invalid date string");

        let date;
        let year, month, day, hours = 0, minutes = 0;

        if(dateString.includes(" ")) {

            // Formato con hora (YYYY-MM-DD HH:mm)
            const [datePart, timePart] = dateString.split(" ");
            [year, month, day] = datePart.split("-").map(Number);
            [hours, minutes] = timePart.split(":").map(Number);

        }else {

            // Formato sin hora (YYYY-MM-DD)
            [year, month, day] = dateString.split("-").map(Number);

        }

        // Crear la fecha asegurando que respete la zona horaria local
        date = new Date(year, month - 1, day, hours, minutes);

        // Validar si la fecha es válida
        if(isNaN(date.getTime())) {
            throw new Error("Invalid date format. Use 'YYYY-MM-DD' or 'YYYY-MM-DD HH:mm'.");
        }

        // Extraer componentes
        const formattedDay = day.toString().padStart(2, "0");
        const formattedMonth = month.toString().padStart(2, "0");

        // Convertir hora a formato 12h
        const ampm = hours >= 12 ? "PM" : "AM";
        const formattedHours = (hours % 12 || 12).toString().padStart(2, "0");
        const formattedMinutes = minutes.toString().padStart(2, "0");

        if(type === "date") {

            return `${formattedDay}-${formattedMonth}-${year}`;

        }else if(type === "weekday_date") {

            const weekday = new Intl.DateTimeFormat(getAppLocale(), {weekday: "long"}).format(date);
            const weekdayCap = weekday.charAt(0).toUpperCase() + weekday.slice(1);
            return `${weekdayCap}, ${formattedDay}-${formattedMonth}-${year}`;

        }else if(type === "weekday_datetime") {

            const weekday = new Intl.DateTimeFormat(getAppLocale(), {weekday: "long"}).format(date);
            const weekdayCap = weekday.charAt(0).toUpperCase() + weekday.slice(1);
            return `${weekdayCap}, ${formattedDay}-${formattedMonth}-${year} · ${formattedHours}:${formattedMinutes} ${ampm}`;

        }else if (type === "datetime") {

            return `${formattedDay}-${formattedMonth}-${year} ${formattedHours}:${formattedMinutes} ${ampm}`;

        }else if (type === "time") {

            return `${formattedHours}:${formattedMinutes} ${ampm}`;

        }

        return `${formattedDay}-${formattedMonth}-${year} ${formattedHours}:${formattedMinutes} ${ampm}`;

    }catch (e) {

        return dateString; // Retorna la fecha original en caso de error

    }

}

export function decodeBase64UTF8(base64) {

    const binary = atob(base64);
    const bytes = Uint8Array.from(binary, char => char.charCodeAt(0));
    const text = new TextDecoder().decode(bytes);

    return text;

}

export function playSound(soundRoute) {

    const audio = new Audio(`/System/assets/audio/utils/${soundRoute}`);

    audio.play()
    .catch(err => {

        console.warn("Error playing audio:", err);

    });

}

export function getAsset(path, {type = "storage", back = 0}) {

    if(["storage"].includes(type)) {

        const baseUrl = `/${type}/`;

        return `${baseUrl}${path}`;

    }else if(["public"].includes(type)) {

        const baseUrl = `/${type}/`;

        return `${baseUrl}${path}`;

    }else if(["none"].includes(type)) {

        return back == 1 ? `../${path}` : `${path}`;

    }

}
