const getTheme = () => {
    return localStorage.getItem('theme')
}

const changeTheme = () => {
    const theme = localStorage.getItem('theme')

    if(theme === 'dark') localStorage.setItem('theme', 'light')
    else localStorage.setItem('theme', 'dark')
}

export {
    getTheme,
    changeTheme
}