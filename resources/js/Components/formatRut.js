const rutCharacters = (value) => {
  const characters = value.toUpperCase().replace(/[^0-9K]/g, '');

  return characters.replace(/K/g, '') + (characters.includes('K') ? 'K' : '');
};

const groupDigits = (digits) => {
  const firstGroupLength = digits.length % 3 || 3;
  const groups = [digits.slice(0, firstGroupLength)];

  for (let index = firstGroupLength; index < digits.length; index += 3) {
    groups.push(digits.slice(index, index + 3));
  }

  return groups.join('.');
};

const positionAfterCharacters = (value, count) => {
  if (count === 0) {
    return 0;
  }

  let characters = 0;

  for (let index = 0; index < value.length; index++) {
    if (!/[0-9K]/.test(value[index])) {
      continue;
    }

    characters++;

    if (characters === count) {
      return index + 1;
    }
  }

  return value.length;
};

export function formatRutInput(value, cursor, previousValue = '', inputType = '') {
  const characters = rutCharacters(value);
  const previousCharacters = rutCharacters(previousValue);
  const isDeletingFromCompleteRut = inputType.startsWith('delete') && previousCharacters.length > characters.length;
  const hasCheckDigit = characters.length > 8 || (characters.length === 8 && !isDeletingFromCompleteRut);
  const body = hasCheckDigit ? characters.slice(0, -1).replace(/\D/g, '') : characters.replace(/\D/g, '');
  const formattedBody = groupDigits(body);
  const formatted = hasCheckDigit ? `${formattedBody}-${characters.slice(-1)}` : formattedBody;
  const charactersBeforeCursor = rutCharacters(value.slice(0, cursor)).length;

  return {
    value: formatted,
    cursor: positionAfterCharacters(formatted, charactersBeforeCursor),
  };
}
