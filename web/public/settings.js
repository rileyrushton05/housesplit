const nicknameForm = document.getElementById('nickname-form');

function showSettings() {
    nicknameForm.elements.nickname.value = currentUser.nickname;
}

async function saveNickname(event) {
    event.preventDefault();
    const result = await api.changeNickname(formValues(nicknameForm));

    if (!result.ok) {
        showMessage(result.data.error || 'Something went wrong');
        return;
    }

    currentUser = result.data.user;
    document.getElementById('user-nickname').textContent = currentUser.nickname;
    showMessage('');

    // reload so the new name shows everywhere
    refreshHouse();
    catchUpFeed();
}

nicknameForm.addEventListener('submit', saveNickname);
