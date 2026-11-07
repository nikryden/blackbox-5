using System;
using System.Collections;
using System.Collections.Generic;
using System.Runtime.Serialization;

namespace Timeonline.Windows.Data;

[Serializable]
public class ObservableSortedDictionary<TKey, TValue> : ObservableDictionary<TKey, TValue>, ISerializable, IDeserializationCallback
{
	private IComparer<DictionaryEntry> _comparer;

	[NonSerialized]
	private SerializationInfo _siInfo;

	public ObservableSortedDictionary(IComparer<DictionaryEntry> comparer)
	{
		_comparer = comparer;
	}

	public ObservableSortedDictionary(IComparer<DictionaryEntry> comparer, IDictionary<TKey, TValue> dictionary)
		: base(dictionary)
	{
		_comparer = comparer;
	}

	public ObservableSortedDictionary(IComparer<DictionaryEntry> comparer, IEqualityComparer<TKey> equalityComparer)
		: base(equalityComparer)
	{
		_comparer = comparer;
	}

	public ObservableSortedDictionary(IComparer<DictionaryEntry> comparer, IDictionary<TKey, TValue> dictionary, IEqualityComparer<TKey> equalityComparer)
		: base(dictionary, equalityComparer)
	{
		_comparer = comparer;
	}

	protected ObservableSortedDictionary(SerializationInfo info, StreamingContext context)
		: base(info, context)
	{
		_siInfo = info;
	}

	protected override bool AddEntry(TKey key, TValue value)
	{
		DictionaryEntry dictionaryEntry = new DictionaryEntry(key, value);
		int insertionIndexForEntry = GetInsertionIndexForEntry(dictionaryEntry);
		_keyedEntryCollection.Insert(insertionIndexForEntry, dictionaryEntry);
		return true;
	}

	protected virtual int GetInsertionIndexForEntry(DictionaryEntry newEntry)
	{
		return BinaryFindInsertionIndex(0, Count - 1, newEntry);
	}

	protected override bool SetEntry(TKey key, TValue value)
	{
		bool flag = _keyedEntryCollection.Contains(key);
		if (flag && value.Equals((TValue)_keyedEntryCollection[key].Value))
		{
			return false;
		}
		if (flag)
		{
			_keyedEntryCollection.Remove(key);
		}
		DictionaryEntry dictionaryEntry = new DictionaryEntry(key, value);
		int insertionIndexForEntry = GetInsertionIndexForEntry(dictionaryEntry);
		_keyedEntryCollection.Insert(insertionIndexForEntry, dictionaryEntry);
		return true;
	}

	private int BinaryFindInsertionIndex(int first, int last, DictionaryEntry entry)
	{
		if (last < first)
		{
			return first;
		}
		int num = first + (last - first) / 2;
		int num2 = _comparer.Compare(_keyedEntryCollection[num], entry);
		if (num2 == 0)
		{
			return num;
		}
		if (num2 < 0)
		{
			return BinaryFindInsertionIndex(num + 1, last, entry);
		}
		return BinaryFindInsertionIndex(first, num - 1, entry);
	}

	public override void GetObjectData(SerializationInfo info, StreamingContext context)
	{
		if (info == null)
		{
			throw new ArgumentNullException("info");
		}
		if (!_comparer.GetType().IsSerializable)
		{
			throw new NotSupportedException("The supplied Comparer is not serializable.");
		}
		base.GetObjectData(info, context);
		info.AddValue("_comparer", _comparer);
	}

	public override void OnDeserialization(object sender)
	{
		if (_siInfo != null)
		{
			_comparer = (IComparer<DictionaryEntry>)_siInfo.GetValue("_comparer", typeof(IComparer<DictionaryEntry>));
		}
		base.OnDeserialization(sender);
	}
}
