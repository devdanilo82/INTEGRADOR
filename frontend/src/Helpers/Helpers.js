/*
 * Convierte un objeto file a base64
*/
export function fileToBase64(file) {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => {
            resolve(reader.result.split(',')[1]) // Extract base64 string from data URL
            // resolve(reader.result); // Extract base64 string from data URL
        };
        reader.onerror = reject
        reader.readAsDataURL(file)
    })
}

/*
 * Esta función permite realizar la validación de un arreglo de forms (refs)
 * cuando la validación falla, los tabs asociados a la función se pondrán de 
 * color rojo, alertando que falta llenar campos
 */
export async function validator(formRefArr, tabs) {
    let isValid = true
    const promises = []

    formRefArr.forEach((form, i) => {
        const promise = form.value.validate().then(({ valid }) => {
            if (!valid) {
                isValid = false
                tabs[i].value = 'text-red'
            } else {
                tabs[i].value = ''
            }
        })

        promises.push(promise);
    })

    await Promise.all(promises)

    return isValid
}