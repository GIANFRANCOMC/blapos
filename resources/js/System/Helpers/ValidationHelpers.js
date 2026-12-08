/**
 * Helpers de validación
 * Funciones reutilizables para validación de formularios
 */

import * as Utils from "./Utils.js";
import {countTextLength} from "../../Shared/TextLength.js";

function validationMessage(rules, rule, fallback) {
    const message = rules.messages?.[rule];
    return typeof message === "string" && message.trim() ? message.trim() : fallback;
}

/**
 * Valida un campo según reglas
 */
export function validateField(value, rules, fieldName = "") {
    const errors = [];
    const label = typeof fieldName === "string" ? fieldName.trim() : "";
    const context = label ? ` en «${label}»` : "";

    const isDefined = rules.contract === true
        ? candidate => candidate !== null && candidate !== undefined && candidate !== "" && (!Array.isArray(candidate) || candidate.length > 0)
        : candidate => Utils.isDefined({value: candidate});

    if (rules.required && !isDefined(value)) {
        errors.push(validationMessage(rules, "required", label ? `Completa «${label}».` : "Completa este campo."));
    }

    if (rules.email && isDefined(value) && !Utils.isValidEmail(value)) {
        errors.push(validationMessage(rules, "email", `Ingresa un correo electrónico válido${context}.`));
    }

    if (rules.url && isDefined(value) && !Utils.isValidUrl(value)) {
        errors.push(validationMessage(rules, "url", `Ingresa una dirección web válida${context}.`));
    }

    if (rules.ip && isDefined(value) && !Utils.isValidIp(value)) {
        errors.push(validationMessage(rules, "ip", `Ingresa una dirección IP válida${context}.`));
    }

    if (rules.number && isDefined(value) && !Utils.isNumber({ value, minValue: rules.min ?? 0 })) {
        errors.push(validationMessage(rules, "number", `Ingresa un número válido${context}.`));
    }

    if (rules.min !== undefined && rules.min !== null && isDefined(value) && Number(value) < rules.min) {
        errors.push(validationMessage(rules, "min", `Ingresa ${rules.min} o más${context}.`));
    }

    if (rules.max !== undefined && rules.max !== null && isDefined(value) && Number(value) > rules.max) {
        errors.push(validationMessage(rules, "max", `Ingresa ${rules.max} o menos${context}.`));
    }

    // Ejecutar validación custom primero, ya que si falla el formato básico,
    // no tiene sentido validar longitud u otras reglas
    if (rules.custom && typeof rules.custom === "function") {
        const customError = rules.custom(value);
        if (customError) {
            errors.push(validationMessage(rules, "custom", customError));
            // Conservar la prioridad actual antes de comprobar la longitud.
            return errors;
        }
    }

    // Solo validar longitud si no hay error custom (formato básico correcto)
    if (rules.minLength && isDefined(value) && countTextLength(value, rules.lengthUnit) < rules.minLength) {
        errors.push(validationMessage(rules, "minLength", `Ingresa al menos ${rules.minLength} caracteres${context}.`));
    }

    if (rules.maxLength && isDefined(value) && countTextLength(value, rules.lengthUnit) > rules.maxLength) {
        errors.push(validationMessage(rules, "maxLength", `Usa ${rules.maxLength} caracteres o menos${context}.`));
    }

    // Retornar solo el primer error si hay múltiples
    return errors.length > 0 ? [errors[0]] : errors;
}

/**
 * Valida un formulario completo
 */
export function validateForm(formData, validationRules, config = {}) {
    const result = {
        bool: true,
        errors: {}
    };

    const isDescriptive = config.isDescriptive === true;
    const errorLabels = config.errorLabels || {};

    Object.keys(validationRules).forEach(field => {
        const rules = validationRules[field];
        const value = formData[field];
        const fieldName = isDescriptive ? (errorLabels[field] || "") : "";
        const fieldErrors = validateField(value, rules, fieldName);

        if (fieldErrors.length > 0) {
            result.errors[field] = fieldErrors;
            result.bool = false;
        }
    });

    return result;
}

/**
 * Valida que un valor contenga solo dígitos (0-9)
 * @param {*} value - Valor a validar
 * @param {string} fieldName - Nombre del campo para el mensaje de error (opcional)
 * @returns {string|null} Mensaje de error o null si es válido
 */
export function validateOnlyDigits(value, fieldName = "") {
    if(!value) return null;
    const stringValue = String(value);
    if(!/^\d+$/.test(stringValue)) {
        return fieldName ? `${fieldName}: Debe contener solo números.` : "Debe contener solo números.";
    }
    return null;
}

/**
 * Reglas de validación comunes
 */
export const CommonValidationRules = {
    required: { required: true },
    email: { required: true, email: true },
    url: { required: true, url: true },
    number: { required: true, number: true },
    optionalEmail: { email: true },
    optionalUrl: { url: true },
    optionalNumber: { number: true },
    textMaxLength: (maxLength) => ({ maxLength }),
    textMinLength: (minLength) => ({ required: true, minLength }),
    numberRange: (min, max) => ({ required: true, number: true, min, max }),
    onlyDigits: (fieldName = "") => ({ custom: (value) => validateOnlyDigits(value, fieldName) })
};
